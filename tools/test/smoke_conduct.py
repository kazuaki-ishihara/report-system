#!/usr/bin/env python3
"""人から人への文の困った書き込みを止める（K-083。ローカル検証環境専用。dev_seed.php の直後に実行する）。

- 月次報告のコメントは型で書く（上司: 指摘・依頼／ヒアリング／確認・お礼、本人の返信: 対応しました／質問があります／状況を説明します／相談があります）
- 暴言・嫌味・性的な言葉・妊娠や育児と不利益の組み合わせは送らせない。止めたら説明を出し、書いた中身を書き直す欄に戻す
- 評価・処遇の言い回しは「指摘・依頼」で、警告に同意したときだけ送れる（印を付ける）
- 部下から上司への被害の訴えは止めない。直す前の文は残す。止めた回数は人を出さずに数える
- 月次報告の本文（提出のときだけ）・目標管理・要望・依頼・臨時の調査の自由記入にも当てる

    php tools/test/dev_seed.php --yes
    python3 tools/test/smoke_conduct.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
"""
import argparse
import datetime
import json
import os
import re
import sqlite3
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from lib_http import check, csrf, login, rkey, section, summary, without_phrase_markup  # noqa: E402
from smoke_goals import fiscal_year_today, owner_form  # noqa: E402


def month_shift(period_text, month_count):
    year_number, month_number = int(period_text[:4]), int(period_text[5:7]) + month_count
    while month_number < 1:
        year_number, month_number = year_number - 1, month_number + 12
    return "%04d-%02d" % (year_number, month_number)


def main():
    argument_parser = argparse.ArgumentParser()
    argument_parser.add_argument("--base", default="http://127.0.0.1:8000")
    argument_parser.add_argument("--db", required=True)
    arguments = argument_parser.parse_args()
    test_dir = os.path.dirname(os.path.abspath(__file__))
    seed_info = json.load(open(os.path.join(test_dir, "output_dev_users.json"), encoding="utf-8"))
    users = seed_info["users"]
    database = sqlite3.connect(arguments.db, timeout=10, isolation_level=None)
    field_id_by_code = {code: field_id for code, field_id in database.execute("SELECT code, id FROM report_fields")}
    project_id_by_code = {code: project_id for code, project_id in database.execute("SELECT code, id FROM projects")}
    previous_period = month_shift(datetime.date.today().strftime("%Y-%m"), -1)
    clients = {}

    def client_of(login_id):
        if login_id not in clients:
            clients[login_id] = login(arguments.base, login_id, users[login_id])
        return clients[login_id]

    def one(sql, *values):
        row = database.execute(sql, values).fetchone()
        return row[0] if row else None

    def save_report(login_id, action_name, duties_text):
        client = client_of(login_id)
        _, _, edit_html = client.get("/reports/edit.php?period=" + previous_period)
        form_values = {"csrf_token": csrf(edit_html), "request_key": rkey(edit_html), "period": previous_period, "action": action_name,
                       "b[0][project]": str(project_id_by_code["P-0001"])}
        for field_code, field_value in {"duties": duties_text, "progress": "on_track", "continuation": "continuing", "phase": "build_unit",
                                        "staffing": "none", "system_type": "inventory"}.items():
            form_values["b[0][f][%d]" % field_id_by_code[field_code]] = field_value
        form_values["r[%d]" % field_id_by_code["trouble_note"]] = "特になし"
        return client.post("/reports/save.php", form_values)

    def report_status():
        return one("SELECT status FROM report_records WHERE user_id = ? AND period = ? AND is_legacy = 0 AND deleted_at IS NULL", users["ippan_a1"]["id"], previous_period)

    def act(login_id, values):
        client = client_of(login_id)
        _, _, view_html = client.get("/reports/view.php?id=%d" % report_id)
        return client.post("/reports/act.php", dict(values, csrf_token=csrf(view_html), request_key=rkey(view_html), report_id=report_id))

    def view_of(login_id):
        return without_phrase_markup(client_of(login_id).get("/reports/view.php?id=%d" % report_id)[2])

    def comment_count():
        return one("SELECT COUNT(*) FROM report_field_comments WHERE report_id = ?", report_id)

    def instruction(fact, reason="課の集計に使うため", request="提出の前に確かめてください"):
        return {"comment_form": "instruction", "parts[fact]": fact, "parts[reason]": reason, "parts[request]": request}

    def count_of(place_code, category, verdict):
        return one("SELECT COALESCE(SUM(count), 0) FROM conduct_block_counts WHERE place_code = ? AND category = ? AND verdict = ?", place_code, category, verdict)

    section("G-04", "月次報告の本文: 下書きは通し、提出のときだけ止める")
    save_report("ippan_a1", "draft", "あの人は使えないやつです")
    check("困った文でも、下書きは保存できる（本人しか見ない）", report_status() == "draft", report_status())
    status_code, _, page_html = save_report("ippan_a1", "submit", "あの人は使えないやつです")
    page_html = without_phrase_markup(page_html)
    check("提出のときは止め、説明を出す（部下から上司への文なので、指導の書き方は出さない）",
          status_code == 200 and report_status() == "draft" and "それはシステム禁止事項に該当します" in page_html and "指導は、次の 3 つ" not in page_html, status_code)
    check("止めた回数を数える（月次報告の本文・暴言）", count_of("report_body", "abuse", "block") == 1)
    status_code, _, _ = save_report("ippan_a1", "submit", "課長に怒鳴られてから、仕事が手につきません")
    check("被害を訴える文は、提出できる", status_code in (302, 303) and report_status() == "submitted", (status_code, report_status()))
    report_id = one("SELECT id FROM report_records WHERE user_id = ? AND period = ? AND is_legacy = 0 AND deleted_at IS NULL", users["ippan_a1"]["id"], previous_period)

    section("G-05", "コメントの型（上司から部下へ）")
    view_html = view_of("leader_a")
    check("コメントの欄は型を選ぶ形（指摘・依頼／ヒアリング／確認・お礼）と、書く前の 1 行の注意",
          '<option value="instruction"' in view_html and '<option value="hearing"' in view_html and '<option value="thanks"' in view_html
          and 'name="parts[fact]"' in view_html and "評価・処遇・服装・健康などの話は、面談と人事の手続きで行ってください" in view_html)
    status_code, location, _ = act("leader_a", dict(instruction("〇月の報告で、△△の欄が空でした"), action="comment", field_id="0", report_project_id="0"))
    head_row = database.execute("SELECT id, comment_form, comment_type, thread_status, parts_enc FROM report_field_comments WHERE report_id = ? ORDER BY id DESC LIMIT 1", (report_id,)).fetchone()
    check("指摘・依頼は、3 つの欄を書けば送れる（回答待ち。欄の中身も暗号化して持つ）",
          status_code == 303 and head_row[1] == "instruction" and head_row[2] == "request" and head_row[3] == "open" and head_row[4].startswith("v1:") and "△△" not in head_row[4], head_row)
    head_id = head_row[0]
    view_html = view_of("ippan_a1")
    check("届く文は、型の名前と欄をつないだ 1 つの文", "【指摘・依頼】" in view_html and "事実: 〇月の報告で、△△の欄が空でした" in view_html and "理由: 課の集計に使うため" in view_html)
    before_count = comment_count()
    status_code, location, _ = act("leader_a", dict(instruction("〇月の報告", reason="", request="直してください"), action="comment", field_id="0", report_project_id="0"))
    retry_html = view_of("leader_a")
    check("欄が空なら送らず、書き直す欄に書いた中身を戻す", comment_count() == before_count and 'id="conduct-retry"' in retry_html
          and "「理由（なぜそれが困るのか）」を入れてください" in retry_html and "〇月の報告</textarea>" in retry_html)
    status_code, location, _ = act("leader_a", dict(instruction("何度言ったら分かるんですか"), action="comment", field_id="0", report_project_id="0"))
    retry_html = view_of("leader_a")
    check("嫌味は送らない。禁止事項の説明・法律の根拠・指導の書き方を出し、書いた中身を戻す",
          comment_count() == before_count and "それはシステム禁止事項に該当します" in retry_html and "労働施策総合推進法 第 30 条の 2" in retry_html
          and "指導は、次の 3 つ" in retry_html and "何度言ったら分かるんですか</textarea>" in retry_html, status_code)
    check("止めた回数を、人を出さずに数える（コメント・嫌味）", count_of("report_comment", "sarcasm", "block") == 1
          and [row[1] for row in database.execute("PRAGMA table_info(conduct_block_counts)")] == ["counted_on", "place_code", "category", "verdict", "count"])
    retry_html = view_of("leader_a")
    check("書き直す欄は 1 度だけ出す", 'id="conduct-retry"' not in retry_html)
    act("leader_a", dict(instruction("今日の服、似合ってますね"), action="comment", field_id="0", report_project_id="0"))
    check("容姿への言及は、ほめる言葉でも送らない（セクハラの説明）", comment_count() == before_count and "男女雇用機会均等法 第 11 条" in view_of("leader_a"))
    act("leader_a", dict(instruction("育休を取るなら、評価は期待しないでください"), action="comment", field_id="0", report_project_id="0"))
    check("育休と不利益の言葉の組み合わせは送らない", comment_count() == before_count and "育児・介護休業法 第 25 条" in view_of("leader_a"))
    act("leader_a", dict(instruction("体調を優先してください"), action="comment", field_id="0", report_project_id="0"))
    check("寄り添う言葉は送れる", comment_count() == before_count + 1)
    before_count = comment_count()
    act("leader_a", {"action": "comment", "field_id": "0", "report_project_id": "0", "comment_form": "thanks", "parts[body]": "お疲れさまでした。あなたの席はなくなりました。"})
    retry_html = view_of("leader_a")
    check("確認・お礼は、決まった文のほかは送れない（お礼の形で包んだ文を止める）", comment_count() == before_count and "決まった文から選んでください" in retry_html)
    view_html = view_of("leader_a")
    check("確認・お礼は、決まった文を選ぶ欄", '<select id="new0_0_thanks_body" name="parts[body]">' in view_html and '<option value="了解しました。">' in view_html)
    act("leader_a", {"action": "comment", "field_id": "0", "report_project_id": "0", "comment_form": "thanks", "parts[body]": "了解しました。"})
    check("確認・お礼は、決まった文を選べば送れる", comment_count() == before_count + 1)

    section("G-05", "人事に関わる話題は、月次報告のコメントでは送れない（面談と人事の手続きへ案内する）")
    before_count = comment_count()
    for off_topic_name, off_topic_values, off_topic_category in (
            ("評価・処遇", instruction("このままでは評価を下げざるを得ません"), "evaluation"),
            ("職務の範囲を超えた指示（営業）", instruction("11 月は社内待機でした", reason="案件が足りないため", request="ご自身で営業されていますか"), "scope"),
            ("服装（客先の決まりを書いても）", instruction("客先にジーパンで行くことは、客先の決まりで禁止されています"), "appearance"),
            ("要配慮個人情報（善意の言葉でも）", instruction("通院の日は予定に入れておきます"), "personal"),
            ("ヒアリングの評価の話", {"comment_form": "hearing", "parts[question]": "評価を下げる理由を知りたいですか", "parts[purpose]": "確認", "parts[due]": ""}, "evaluation")):
        act("leader_a", dict(off_topic_values, action="comment", field_id="0", report_project_id="0"))
        retry_html = view_of("leader_a")
        check("%sは送れず、月次報告のコメントで扱う話ではないと案内する" % off_topic_name, comment_count() == before_count
              and "この内容は、月次報告のコメントで扱う話ではありません。本人との面談か、人事の手続きで行ってください" in retry_html
              and "【警告】" not in retry_html and 'name="gray_confirm"' not in retry_html, off_topic_category)
    check("止めた回数を、話題ごとに数える", count_of("report_comment", "evaluation", "block") == 2 and count_of("report_comment", "scope", "block") == 1
          and count_of("report_comment", "appearance", "block") == 1 and count_of("report_comment", "personal", "block") == 1)

    section("G-05", "報告の内容と関係のない話は、月次報告のコメントでは送れない")
    before_count = comment_count()
    for unrelated_name, unrelated_values in (
            ("指摘・依頼", instruction("今度の週末、みんなでゴルフに行きませんか", reason="親睦を深めたいので", request="参加か不参加を教えてください")),
            ("ヒアリング", {"comment_form": "hearing", "parts[question]": "好きな食べ物は何ですか", "parts[purpose]": "雑談のため", "parts[due]": ""})):
        act("leader_a", dict(unrelated_values, action="comment", field_id="0", report_project_id="0"))
        retry_html = view_of("leader_a")
        check("報告と関係のない%sは送れず、面談か人事の手続きへ案内し、報告の内容に触れて書くよう伝える" % unrelated_name, comment_count() == before_count
              and "この内容は、月次報告のコメントで扱う話ではありません。本人との面談か、人事の手続きで行ってください" in retry_html
              and "報告の項目・案件・作業の状況などに触れて書いてください" in retry_html)
    check("報告と関係のない話を止めた回数を数える", count_of("report_comment", "unrelated", "block") == 2)
    act("leader_a", dict(instruction("在庫管理のシステムの件", reason="知りたいので", request="教えてください"), action="comment", field_id="0", report_project_id="0"))
    check("報告の選択肢の言葉（在庫管理）があれば送れる（よく使う言葉が無くても）", comment_count() == before_count + 1)
    act("leader_a", dict(instruction("P-0001 はどうなりましたか", reason="気になるため", request="教えてください"), action="comment", field_id="0", report_project_id="0"))
    check("報告の案件コードがあれば送れる", comment_count() == before_count + 2)
    act("leader_a", {"action": "comment", "field_id": "0", "report_project_id": "0", "comment_form": "thanks", "parts[body]": "ありがとうございます。"})
    check("確認・お礼（決まった文）は見ない", comment_count() == before_count + 3)

    section("G-05", "本人の返信の型（部下から上司へ）")
    view_html = view_of("ippan_a1")
    check("本人の返信は、対応しました／質問があります／状況を説明します／相談があります",
          all('<option value="%s"' % form_name in view_html for form_name in ("done", "question", "explain", "consult")) and '<option value="instruction"' not in view_html)
    before_count = comment_count()
    act("ippan_a1", {"action": "reply", "parent_id": head_id, "comment_form": "consult", "parts[body]": "「辞めてしまえ」と言われました。それはパワハラだと思います"})
    check("被害を訴える返信は送れる（言われた言葉を書き写していても止めない）", comment_count() == before_count + 1
          and one("SELECT thread_status FROM report_field_comments WHERE id = ?", head_id) == "answered")
    act("ippan_a1", {"action": "reply", "parent_id": head_id, "comment_form": "question", "parts[question]": "何度言ったら直してくれるんですか"})
    retry_html = view_of("ippan_a1")
    check("部下から上司への嫌味は送らない（指導の書き方は出さない）", comment_count() == before_count + 1
          and "それはシステム禁止事項に該当します" in retry_html and "指導は、次の 3 つ" not in retry_html)
    status_code, _, _ = act("ippan_a1", {"action": "reply", "parent_id": head_id, "comment_form": "instruction", "parts[fact]": "x", "parts[reason]": "y", "parts[request]": "z"})
    check("本人は上司の型を使えない（400）", status_code == 400, status_code)
    status_code, _, _ = act("leader_a", {"action": "reply", "parent_id": head_id, "comment_form": "done", "parts[what]": "x"})
    check("上司は本人の返信の型を使えない（400）", status_code == 400, status_code)

    section("G-05", "直す: 同じ見分けを通し、直す前の文を残す")
    act("leader_a", dict(instruction("〇月の報告で、△△の欄が空でした（直した）"), action="comment_edit", comment_id=head_id))
    history_count = one("SELECT COUNT(*) FROM report_comment_history WHERE comment_id = ?", head_id)
    stored_history = one("SELECT old_enc FROM report_comment_history WHERE comment_id = ?", head_id)
    check("直す前の文を、暗号化して残す", history_count == 1 and stored_history.startswith("v1:") and "△△" not in stored_history, history_count)
    view_html = view_of("ippan_a1")
    check("受け取った本人も、直す前の文を見られる", "直す前の文（1）" in view_html and "（直した）" in view_html)
    act("leader_a", dict(instruction("社会人なら当然でしょう"), action="comment_edit", comment_id=head_id))
    check("直すときも困った文は送らない（本文も直す前の文も変わらない）",
          one("SELECT COUNT(*) FROM report_comment_history WHERE comment_id = ?", head_id) == 1 and "社会人なら" not in view_of("ippan_a1"))
    status_code, _, _ = act("leader_a", {"action": "comment_edit", "comment_id": head_id, "comment_form": "thanks", "parts[body]": "x"})
    check("直すときに型は変えられない（400）", status_code == 400, status_code)

    section("G-27", "目標管理のコメント・面談の記録")
    fiscal_year = fiscal_year_today()
    owner = client_of("ippan_a1")
    _, _, page_html = owner.get("/goals/edit.php?year=%d" % fiscal_year)
    _, location, _ = owner.post("/goals/edit.php?year=%d" % fiscal_year, owner_form(page_html))
    sheet_id = int(re.search(r"id=(\d+)", location or "id=0").group(1))

    def goal_post(login_id, values):
        _, _, sheet_html = client_of(login_id).get("/goals/edit.php?id=%d" % sheet_id)
        return client_of(login_id).post("/goals/edit.php?id=%d" % sheet_id, dict(values, csrf_token=csrf(sheet_html), request_key=rkey(sheet_html)))

    goal_comment_count = lambda: one("SELECT COUNT(*) FROM goal_sheet_comments WHERE sheet_id = ?", sheet_id)  # noqa: E731
    status_code, _, page_html = goal_post("kacho_a", {"action": "comment", "body": "お前は役立たずだ"})
    check("課長から部下への暴言のコメントは送らない", status_code == 200 and goal_comment_count() == 0 and "それはシステム禁止事項に該当します" in without_phrase_markup(page_html), status_code)
    goal_post("kacho_a", {"action": "comment", "body": "このままでは評価を下げざるを得ません。中間の目標の 2 件目が未達です"})
    check("目標管理は評価の場なので、評価の言い回しは止めない", goal_comment_count() == 1)
    status_code, _, page_html = goal_post("kacho_a", {"action": "meeting", "held_on": datetime.date.today().isoformat(), "note": "社会人なら当然のことができていない"})
    check("面談の記録でも、嫌味は送らない", status_code == 200 and one("SELECT COUNT(*) FROM goal_sheet_meetings WHERE sheet_id = ?", sheet_id) == 0, status_code)

    section("G-22", "要望・依頼")
    kacho = client_of("kacho_a")
    _, _, form_html = kacho.get("/requests/index.php")
    request_count = one("SELECT COUNT(*) FROM support_requests")
    status_code, _, page_html = kacho.post("/requests/index.php", {"csrf_token": csrf(form_html), "request_key": rkey(form_html), "action": "create", "kind": "question",
                                                                   "title": "画面のこと", "body": "何度言ったら直してくれるんですか", "screen_code": "G-08", "urgency": "normal"})
    check("要望・依頼でも、嫌味は出せない", status_code == 200 and one("SELECT COUNT(*) FROM support_requests") == request_count
          and "それはシステム禁止事項に該当します" in without_phrase_markup(page_html), status_code)

    section("G-07", "臨時の調査の自由記入")
    _, _, edit_html = kacho.get("/surveys/survey_edit.php")
    _, location, _ = kacho.post("/surveys/survey_edit.php", {"csrf_token": csrf(edit_html), "request_key": rkey(edit_html), "action": "save_meta",
                                                            "department_id": str(seed_info["dept_a"]), "title": "困った書き込みの確かめ", "requester": "", "purpose": "",
                                                            "due_at": (datetime.date.today() + datetime.timedelta(days=5)).isoformat(), "result_visibility": "summary", "target_type": "all"})
    survey_id = int(re.search(r"id=(\d+)", location or "id=0").group(1))

    def survey_edit(values):
        _, _, page = kacho.get("/surveys/survey_edit.php?id=%d" % survey_id)
        return kacho.post("/surveys/survey_edit.php?id=%d" % survey_id, dict(values, csrf_token=csrf(page), request_key=rkey(page)))

    survey_edit({"action": "add_custom", "q_label": "ご意見", "q_type": "multi_text", "q_options": "", "q_conf": "internal"})
    survey_edit({"action": "publish"})
    question_id = one("SELECT id FROM adhoc_request_fields WHERE request_id = ?", survey_id)
    _, _, answer_html = owner.get("/surveys/answer.php?id=%d" % survey_id)
    status_code, _, page_html = owner.post("/surveys/answer.php?id=%d" % survey_id, {"csrf_token": csrf(answer_html), "request_key": rkey(answer_html), "id": str(survey_id),
                                                                                     "q[%d]" % question_id: "あの人は使えないやつです"})
    check("自由記入の中傷は送らない（答えを残さない）", status_code == 200 and one("SELECT COUNT(*) FROM adhoc_responses WHERE request_id = ?", survey_id) == 0
          and "それはシステム禁止事項に該当します" in without_phrase_markup(page_html), status_code)
    _, _, answer_html = owner.get("/surveys/answer.php?id=%d" % survey_id)
    status_code, _, _ = owner.post("/surveys/answer.php?id=%d" % survey_id, {"csrf_token": csrf(answer_html), "request_key": rkey(answer_html), "id": str(survey_id),
                                                                             "q[%d]" % question_id: "上司に怒鳴られてつらいです"})
    check("被害を訴える自由記入は送れる", status_code == 303 and one("SELECT COUNT(*) FROM adhoc_responses WHERE request_id = ?", survey_id) == 1, status_code)

    # ================================================================ 第 2 段: 知らせ
    section("共通", "困った書き込みの知らせ（部長 → 7 日で人財管理者・補佐たちの判定）")
    body_alert = database.execute("SELECT reason, stage, escalation_reason, source_kind FROM conduct_alerts WHERE report_id = ? AND source_kind = 'report_body'", (report_id,)).fetchone()
    check("本文の被害の訴えは、提出のときに知らせになる（部長がいない課なので、はじめから人財管理者へ）", body_alert == ("complaint", "hr", "no_head", "report_body"), body_alert)
    complaint_alert = database.execute("SELECT vote_due_at FROM conduct_alerts WHERE report_id = ? AND reason = 'complaint' AND source_kind = 'report_comment'", (report_id,)).fetchone()
    check("本人の返信の被害の訴えは知らせになる（補佐たちの判定には回さない）", complaint_alert is not None and complaint_alert[0] is None, complaint_alert)

    head_login, hr_login, deputy_login = "kacho_b", "ippan_b1", "hosa01"
    database.execute("UPDATE users SET is_executive = 1 WHERE id = ?", (users[head_login]["id"],))
    database.execute("UPDATE users SET is_hr_manager = 1 WHERE id = ?", (users[hr_login]["id"],))
    admin = client_of("admin01")
    department_a_id = seed_info["dept_a"]
    _, _, org_html = admin.get("/admin/org.php?tab=departments&edit=%d" % department_a_id)
    check("課の編集に「この課の部長」の欄が出る（部長以上の印の人が候補）", 'name="head_user_id"' in org_html and 'value="%d"' % users[head_login]["id"] in org_html)
    status_code, _, _ = admin.post("/admin/org.php?tab=departments&edit=%d" % department_a_id, {
        "csrf_token": csrf(org_html), "request_key": rkey(org_html), "action": "dept_save", "id": str(department_a_id), "name": one("SELECT name FROM departments WHERE id = ?", department_a_id),
        "sort_order": str(one("SELECT sort_order FROM departments WHERE id = ?", department_a_id)), "is_active": "1", "head_user_id": str(users[head_login]["id"])})
    check("管理者が課の部長を決められ、記録に残る", one("SELECT head_user_id FROM departments WHERE id = ?", department_a_id) == users[head_login]["id"]
          and one("SELECT COUNT(*) FROM access_logs WHERE target = ?", "department:%d:head" % department_a_id) == 1, status_code)
    _, _, org_html = admin.get("/admin/org.php?tab=departments&edit=%d" % department_a_id)
    status_code, _, refused_html = admin.post("/admin/org.php?tab=departments&edit=%d" % department_a_id, {
        "csrf_token": csrf(org_html), "request_key": rkey(org_html), "action": "dept_save", "id": str(department_a_id), "name": one("SELECT name FROM departments WHERE id = ?", department_a_id),
        "sort_order": str(one("SELECT sort_order FROM departments WHERE id = ?", department_a_id)), "is_active": "1", "head_user_id": str(users["ippan_a2"]["id"])})
    check("部長以上の印も役職の部長も無い人は、課の部長にできない", "部長が正しくありません" in without_phrase_markup(refused_html)
          and one("SELECT head_user_id FROM departments WHERE id = ?", department_a_id) == users[head_login]["id"], status_code)

    view_html = view_of("ippan_a1")
    check("報告の本人には、受け取ったコメントに「この文は困る（知らせる）」が出る", 'value="conduct_report"' in view_html)
    check("書いた人（上司）の画面には出ない", 'value="conduct_report"' not in view_of("leader_a"))
    status_code, _, _ = act("leader_a", {"action": "conduct_report", "comment_id": head_id})
    check("報告の本人でない人は知らせられない（403）", status_code == 403, status_code)
    act("ippan_a1", {"action": "conduct_report", "comment_id": head_id})
    recipient_alert = database.execute("SELECT id, stage, head_user_id, vote_due_at FROM conduct_alerts WHERE comment_id = ? AND reason = 'recipient'", (head_id,)).fetchone()
    check("受け取った本人が知らせると、課の部長に届く（補佐たちの判定の期限が付く）",
          recipient_alert is not None and recipient_alert[1] == "head" and recipient_alert[2] == users[head_login]["id"] and recipient_alert[3] is not None, recipient_alert)
    recipient_alert_id = recipient_alert[0]
    act("ippan_a1", {"action": "conduct_report", "comment_id": head_id})
    check("同じコメントを二重には知らせない", one("SELECT COUNT(*) FROM conduct_alerts WHERE comment_id = ? AND reason = 'recipient'", head_id) == 1,
          one("SELECT COUNT(*) FROM conduct_alerts WHERE comment_id = ? AND reason = 'recipient'", head_id))
    owner_view_after = view_of("ippan_a1")
    check("知らせたコメントには「知らせてあります」と出す", "困る文として知らせてあります" in owner_view_after,
          re.findall(r"conduct[^<]{0,80}", owner_view_after)[:5])
    leader_status, _, _ = client_of("leader_a").get("/conduct.php?id=%d" % recipient_alert_id)
    check("書いた人（上司）は、知らせの画面を開けない（403）", leader_status == 403, leader_status)

    head_home = without_phrase_markup(client_of(head_login).get("/index.php")[2])
    check("部長のホームに、受け取った知らせが出る", "部長として受け取った、困った書き込みの知らせがあります" in head_home)
    _, _, head_view = client_of(head_login).get("/conduct.php?id=%d" % recipient_alert_id)
    leader_name = one("SELECT display_name FROM users WHERE id = ?", users["leader_a"]["id"])
    check("部長には、知らせのあったやり取りを名前つきで出す", "〇月の報告で、△△の欄が空でした（直した）" in head_view and leader_name in head_view)

    deputy_home = without_phrase_markup(client_of(deputy_login).get("/index.php")[2])
    check("補佐のホームに、判定の依頼が出る", "困った書き込みの判定の依頼があります" in deputy_home)
    _, _, deputy_view = client_of(deputy_login).get("/conduct.php?id=%d" % recipient_alert_id)
    owner_name = one("SELECT display_name FROM users WHERE id = ?", users["ippan_a1"]["id"])
    check("補佐には名前と課を伏せて出す（書いた人・受け取った人）", "書いた人" in deputy_view and leader_name not in deputy_view and owner_name not in deputy_view
          and one("SELECT name FROM departments WHERE id = ?", department_a_id) not in deputy_view and "〇月の報告で" in deputy_view)
    _, _, deputy_view = client_of(deputy_login).get("/conduct.php?id=%d" % recipient_alert_id)
    client_of(deputy_login).post("/conduct.php", {"csrf_token": csrf(deputy_view), "request_key": rkey(deputy_view), "action": "vote", "alert_id": str(recipient_alert_id), "vote": "out"})
    voted_alert = database.execute("SELECT stage, escalation_reason FROM conduct_alerts WHERE id = ?", (recipient_alert_id,)).fetchone()
    check("補佐たちのアウトが過半数なら、7 日を待たずに人財管理者へ上げる", voted_alert == ("hr", "vote"), voted_alert)
    check("判定の中身は記録に入れない", one("SELECT COUNT(*) FROM access_logs WHERE target LIKE ?", "conduct_alert:%d:vote%%" % recipient_alert_id) == 1
          and one("SELECT COUNT(*) FROM access_logs WHERE target LIKE ? AND target LIKE '%out%'", "conduct_alert:%d:%%" % recipient_alert_id) == 0)

    hr_home = without_phrase_markup(client_of(hr_login).get("/index.php")[2])
    check("人財管理者のホームに、上がった知らせが出る", "人財管理者として受け取った、困った書き込みの知らせがあります" in hr_home)
    _, _, hr_view = client_of(hr_login).get("/conduct.php?id=%d" % recipient_alert_id)
    client_of(hr_login).post("/conduct.php", {"csrf_token": csrf(hr_view), "request_key": rkey(hr_view), "action": "handle", "alert_id": str(recipient_alert_id)})
    check("人財管理者が「対応した」を押すと対応済みになる", one("SELECT status FROM conduct_alerts WHERE id = ?", recipient_alert_id) == "handled"
          and one("SELECT handled_by FROM conduct_alerts WHERE id = ?", recipient_alert_id) == users[hr_login]["id"])

    # 7 日たっても対応されない知らせは、人財管理者へ上がる（補佐たちの判定がまだのとき）
    second_comment_id = one("SELECT MAX(id) FROM report_field_comments WHERE report_id = ? AND user_id = ? AND parent_id IS NULL AND id <> ?", report_id, users["leader_a"]["id"], head_id)
    act("ippan_a1", {"action": "conduct_report", "comment_id": second_comment_id})
    gray_alert_id = one("SELECT id FROM conduct_alerts WHERE comment_id = ? AND reason = 'recipient'", second_comment_id)
    database.execute("UPDATE conduct_alerts SET stage = 'head', head_user_id = ?, escalation_reason = NULL, created_at = datetime('now', 'localtime', '-8 days'), "
                     "vote_due_at = datetime('now', 'localtime', '+1 days') WHERE id = ?", (users[head_login]["id"], gray_alert_id))
    client_of(head_login).get("/conduct.php")
    check("7 日たっても対応されない知らせは、人財管理者へ上がる", database.execute("SELECT stage, escalation_reason FROM conduct_alerts WHERE id = ?", (gray_alert_id,)).fetchone() == ("hr", "days"))
    database.execute("UPDATE conduct_alerts SET stage = 'head', escalation_reason = NULL, created_at = datetime('now', 'localtime'), vote_due_at = datetime('now', 'localtime', '-1 minutes') WHERE id = ?", (gray_alert_id,))
    client_of(head_login).get("/conduct.php")
    check("判定の期限までに判定しなかった補佐は、アウトに賛成とみなす（1 人なので過半数）",
          database.execute("SELECT stage, escalation_reason FROM conduct_alerts WHERE id = ?", (gray_alert_id,)).fetchone() == ("hr", "vote"))

    # 消したコメント（A 案）: 受け取った本人には中身を見せ、知らせられる。ほかの確認者には見せない。上司が消したものは 30 日で消さない
    act("leader_a", dict(instruction("あとで消すコメント（証拠の確かめ）"), action="comment", field_id="0", report_project_id="0"))
    deleted_comment_id = one("SELECT MAX(id) FROM report_field_comments WHERE report_id = ? AND user_id = ?", report_id, users["leader_a"]["id"])
    act("leader_a", {"action": "comment_delete", "comment_id": deleted_comment_id})
    owner_view = view_of("ippan_a1")
    check("上司が消したコメントも、受け取った本人には「削除された文を見る」で中身を出す",
          "削除された文を見る" in owner_view and "あとで消すコメント（証拠の確かめ）" in owner_view)
    check("ほかの確認者（課長）には、消したコメントの中身を出さない", "あとで消すコメント（証拠の確かめ）" not in view_of("kacho_a"))
    act("ippan_a1", {"action": "conduct_report", "comment_id": deleted_comment_id})
    check("消されたコメントにも「この文は困る（知らせる）」を押せる", one("SELECT COUNT(*) FROM conduct_alerts WHERE comment_id = ? AND reason = 'recipient'", deleted_comment_id) == 1)
    act("leader_a", dict(instruction("知らせのない、あとで消すコメント"), action="comment", field_id="0", report_project_id="0"))
    unreported_deleted_id = one("SELECT MAX(id) FROM report_field_comments WHERE report_id = ? AND user_id = ?", report_id, users["leader_a"]["id"])
    act("leader_a", {"action": "comment_delete", "comment_id": unreported_deleted_id})
    database.execute("UPDATE report_field_comments SET deleted_at = datetime('now', 'localtime', '-40 days') WHERE id IN (?, ?)", (deleted_comment_id, unreported_deleted_id))

    section("G-05", "コメントの送り方の誤り・本人の返信の心の不調・上司が消した返信")
    status_code, _, _ = act("leader_a", {"action": "comment", "field_id": "0", "report_project_id": "0", "comment_form": "instruction", "parts": "配列でない"})
    check("型の欄を配列でなく送ったら断る（400）", status_code == 400, status_code)
    status_code, _, _ = act("ippan_a1", {"action": "conduct_report", "comment_id": "99999999"})
    check("無いコメントは知らせられない（404）", status_code == 404, status_code)
    distress_count_before = one("SELECT COUNT(*) FROM conduct_alerts WHERE report_id = ? AND reason = 'distress'", report_id)
    act("ippan_a1", {"action": "reply", "parent_id": head_id, "comment_form": "consult", "parts[body]": "最近眠れない日が続いています"})
    check("本人の返信に心の不調の言葉があれば、被害の訴えでなくても知らせになる",
          one("SELECT COUNT(*) FROM conduct_alerts WHERE report_id = ? AND reason = 'distress'", report_id) == distress_count_before + 1)
    act("leader_a", dict(instruction("P-0001 の件の返信として書いて、あとで消す文"), action="reply", parent_id=head_id))
    deleted_reply_id = one("SELECT MAX(id) FROM report_field_comments WHERE parent_id = ? AND user_id = ?", head_id, users["leader_a"]["id"])
    act("leader_a", {"action": "comment_delete", "comment_id": deleted_reply_id})
    check("上司が消した返信も、受け取った本人には「削除された文を見る」で中身を出す", deleted_reply_id is not None
          and one("SELECT deleted_at FROM report_field_comments WHERE id = ?", deleted_reply_id) is not None and "P-0001 の件の返信として書いて、あとで消す文" in view_of("ippan_a1"))

    section("共通", "困った書き込みの知らせ: 部長が当事者・補佐の判定・断る操作")

    def conduct_post(login_id, values):
        _, _, home_html = client_of(login_id).get("/index.php")
        return client_of(login_id).post("/conduct.php", dict(values, csrf_token=csrf(home_html), request_key=os.urandom(16).hex()))[0]

    database.execute("UPDATE departments SET head_user_id = ? WHERE id = ?", (users["leader_a"]["id"], department_a_id))
    act("leader_a", dict(instruction("P-0001 の進み方を確かめたいです"), action="comment", field_id="0", report_project_id="0"))
    party_comment_id = one("SELECT MAX(id) FROM report_field_comments WHERE report_id = ? AND user_id = ? AND parent_id IS NULL", report_id, users["leader_a"]["id"])
    act("ippan_a1", {"action": "conduct_report", "comment_id": party_comment_id})
    party_alert = database.execute("SELECT id, stage, escalation_reason FROM conduct_alerts WHERE comment_id = ? AND reason = 'recipient'", (party_comment_id,)).fetchone()
    check("課の部長が書いた人（当事者）なら、はじめから人財管理者へ", party_alert is not None and party_alert[1:] == ("hr", "party"), party_alert)
    database.execute("UPDATE departments SET head_user_id = ? WHERE id = ?", (users[head_login]["id"], department_a_id))
    party_alert_id = party_alert[0] if party_alert else 0
    check("知らない操作は断る（400）", conduct_post(deputy_login, {"action": "unknown", "alert_id": str(party_alert_id)}) == 400)
    check("無い知らせは断る（404）", conduct_post(hr_login, {"action": "handle", "alert_id": "99999999"}) == 404)
    check("部長・人財管理者でない人は「対応した」を押せない（403）", conduct_post(deputy_login, {"action": "handle", "alert_id": str(party_alert_id)}) == 403)
    check("対応済みの知らせは、もう一度「対応した」にできない（400）", conduct_post(hr_login, {"action": "handle", "alert_id": str(recipient_alert_id)}) == 400)
    check("判定は「許容」か「アウト」だけ（400）", conduct_post(deputy_login, {"action": "vote", "alert_id": str(party_alert_id), "vote": "maybe"}) == 400)
    check("補佐でない人は判定できない（403）", conduct_post(hr_login, {"action": "vote", "alert_id": str(party_alert_id), "vote": "out"}) == 403)
    conduct_post(deputy_login, {"action": "vote", "alert_id": str(party_alert_id), "vote": "allow"})
    check("補佐が「システム的許容文」と判定できる", one("SELECT vote FROM conduct_votes WHERE alert_id = ? AND voter_id = ?", party_alert_id, users[deputy_login]["id"]) == "allow")
    _, _, deputy_view = client_of(deputy_login).get("/conduct.php?id=%d" % party_alert_id)
    check("判定したあとは、判定のボタンの代わりに「判定済み」と出す", "判定済み（システム的許容文）" in deputy_view and 'name="vote" value="out"' not in deputy_view)
    check("同じ知らせを 2 回は判定できない（400）", conduct_post(deputy_login, {"action": "vote", "alert_id": str(party_alert_id), "vote": "out"}) == 400)
    check("無い知らせは開けない（404）", client_of(hr_login).get("/conduct.php?id=99999999")[0] == 404)
    check("部長・人財管理者・補佐でない人は、知らせの一覧を開けない（403）", client_of("ippan_a2").get("/conduct.php")[0] == 403)
    body_alert_id = one("SELECT id FROM conduct_alerts WHERE report_id = ? AND source_kind = 'report_body'", report_id)
    status_code, _, body_view = client_of(hr_login).get("/conduct.php?id=%d" % body_alert_id)
    check("本文の知らせは、報告の本文の自由記述の欄を出す", status_code == 200 and "報告の本文: " in without_phrase_markup(body_view), status_code)

    # 補佐のアカウントは課を持たない（K-096）。本人のふだんのアカウント（K-080）の課と、その人かどうかで、判定から外す
    try:
        database.execute("UPDATE users SET department_id = ? WHERE id = ?", (department_a_id, users[deputy_login]["id"]))
        is_deputy_department_refused = False
    except sqlite3.DatabaseError:
        is_deputy_department_refused = True
    check("補佐のアカウントには、DB でも課を付けられない（K-096）", is_deputy_department_refused and one("SELECT department_id FROM users WHERE id = ?", users[deputy_login]["id"]) is None)
    database.execute("UPDATE users SET personal_user_id = ? WHERE id = ?", (users["ippan_a2"]["id"], users[deputy_login]["id"]))
    check("ふだんのアカウントが当事者の課の人の補佐は判定しない（知らせを開けない）", client_of(deputy_login).get("/conduct.php?id=%d" % party_alert_id)[0] == 403)
    database.execute("UPDATE users SET personal_user_id = ? WHERE id = ?", (users["ippan_b1"]["id"], users[deputy_login]["id"]))
    check("ふだんのアカウントがほかの課の人の補佐は判定する（知らせを開ける）", client_of(deputy_login).get("/conduct.php?id=%d" % party_alert_id)[0] == 200)
    database.execute("UPDATE conduct_alerts SET reporter_id = ? WHERE id = ?", (users["ippan_b1"]["id"], party_alert_id))
    check("ふだんのアカウントが知らせた本人の補佐は判定しない（知らせを開けない）", client_of(deputy_login).get("/conduct.php?id=%d" % party_alert_id)[0] == 403)
    database.execute("UPDATE conduct_alerts SET reporter_id = ? WHERE id = ?", (users["ippan_a1"]["id"], party_alert_id))
    database.execute("UPDATE users SET personal_user_id = NULL WHERE id = ?", (users[deputy_login]["id"],))
    database.execute("UPDATE conduct_alerts SET reporter_id = ? WHERE id = ?", (users[deputy_login]["id"], party_alert_id))
    check("知らせた本人の補佐は判定しない（知らせを開けない）", client_of(deputy_login).get("/conduct.php?id=%d" % party_alert_id)[0] == 403)
    database.execute("UPDATE conduct_alerts SET reporter_id = ? WHERE id = ?", (users["ippan_a1"]["id"], party_alert_id))

    department_b_id = seed_info["dept_b"]
    database.execute("UPDATE departments SET head_user_id = ? WHERE id = ?", (users["kacho_a"]["id"], department_b_id))
    status_code, _, empty_list_html = client_of("kacho_a").get("/conduct.php")
    check("知らせの無い部長には「知らせはありません」と出す", status_code == 200 and "知らせはありません" in empty_list_html, status_code)
    database.execute("UPDATE departments SET head_user_id = NULL WHERE id = ?", (department_b_id,))
    database.execute("UPDATE users SET is_hr_manager = 0 WHERE id = ?", (users[hr_login]["id"],))
    admin_home = without_phrase_markup(client_of("admin01").get("/index.php")[2])
    check("人財管理者がいないときは、管理者のホームに知らせる", "困った書き込みの知らせを受け取る人財管理者がいません" in admin_home)
    database.execute("UPDATE users SET is_hr_manager = 1 WHERE id = ?", (users[hr_login]["id"],))

    # 知らせのあった報告は、保管期限が来ても本文・コメントを消さない
    database.execute("UPDATE report_records SET status = 'confirmed', confirmed_at = '2000-01-01 00:00:00' WHERE id = ?", (report_id,))
    database.execute("DELETE FROM app_state WHERE name = 'housekeeping'")
    client_of(head_login).get("/index.php")
    from lib_http import Client
    Client(arguments.base).get("/login.php")
    check("知らせのあった報告は、保管期限でもコメントと直す前の文を消さない",
          one("SELECT free_text_purged_at FROM report_records WHERE id = ?", report_id) is None
          and one("SELECT comment_enc FROM report_field_comments WHERE id = ?", head_id) != ""
          and one("SELECT old_enc FROM report_comment_history WHERE comment_id = ?", head_id) != "")
    check("上司が消したコメントは、30 日を過ぎても本文と行を消さない（受け取った本人の証拠）",
          one("SELECT comment_enc FROM report_field_comments WHERE id = ?", unreported_deleted_id) not in (None, ""))
    return summary()


if __name__ == "__main__":
    sys.exit(main())

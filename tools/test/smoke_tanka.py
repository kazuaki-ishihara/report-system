#!/usr/bin/env python3
"""業務の振り返り（G-29。単価改定申請書の材料。dev_ono_check8_3_tanka の試作）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

- 本人が書くのは「2．アピールポイント」の 3 つの欄だけ。保存（下書き）・提出。必須は提出のときだけ見る
- 一般職・課長代理の画面には「単価」「申請書」を出さない（URL も /reflection/）。使い道は単価に触れずに本当のことを書く
- 見られる人: 本人・課長・課長代理（一般・主任の分）だけ。下書きは本人だけ。様式の Excel（単価改定申請書）は課長だけ
- 返事: 課長・課長代理が返事をしていない振り返りは、ホームに件数を出す。本人の一覧に「返事あり」
- 項目マスタ: 入力する／しない（しないにした欄は画面に出ず、保存のときに値を消す）・必須・足した項目（共通・課別）・数の種類は無い・無効・並び順・管理する人
- 前回の内容のラベルと「前回の内容を写す」・下書きを消す・コメント（型・困った書き込みを止める）

    php tools/test/dev_seed.php --yes
    python3 tools/test/smoke_tanka.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
"""
import argparse
import io
import json
import os
import re
import sqlite3
import sys
import zipfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from lib_http import check, csrf, login, section, summary, without_phrase_markup  # noqa: E402

FULL_VALUES = {"appeal_skill": "Java を用い、設計から製造まで対応できる。", "appeal_contribution": "障害の調査を早めた。", "appeal_future": "後任の育成ができる。"}
HIDDEN_WORDS = ("単価", "申請書", "/tanka/", "tanka")   # 一般職・課長代理の画面に出さない言葉


def sheet_cells(xlsx_bytes):
    """xlsx の 1 枚目のシートのセル（参照 => 文字）と、つないだセル・ブック"""
    archive = zipfile.ZipFile(io.BytesIO(xlsx_bytes))
    sheet_xml = archive.read("xl/worksheets/sheet1.xml").decode("utf-8")
    shared_strings = [re.sub(r"<[^>]+>", "", item) for item in re.findall(r"<si>(.*?)</si>", archive.read("xl/sharedStrings.xml").decode("utf-8"), re.S)]
    cell_text_by_reference = {}
    for reference, attributes, body in re.findall(r'<c r="([A-Z]+\d+)"([^>]*?)(?:/>|>(.*?)</c>)', sheet_xml, re.S):
        inline_match = re.search(r"<t[^>]*>(.*?)</t>", body or "", re.S)
        value_match = re.search(r"<v>(.*?)</v>", body or "")
        if 't="s"' in attributes and value_match:
            cell_text_by_reference[reference] = shared_strings[int(value_match.group(1))]
        elif inline_match:
            cell_text_by_reference[reference] = inline_match.group(1).replace("&amp;", "&")
        elif value_match:
            cell_text_by_reference[reference] = value_match.group(1)
    return cell_text_by_reference, re.findall(r'<mergeCell ref="([^"]+)"', sheet_xml), archive.read("xl/workbook.xml").decode("utf-8")


def main():
    argument_parser = argparse.ArgumentParser()
    argument_parser.add_argument("--base", default="http://127.0.0.1:8000")
    argument_parser.add_argument("--db", required=True)
    arguments = argument_parser.parse_args()
    test_dir = os.path.dirname(os.path.abspath(__file__))
    seed = json.load(open(os.path.join(test_dir, "output_dev_users.json"), encoding="utf-8"))
    users = seed["users"]
    department_a_id = seed["dept_a"]
    database = sqlite3.connect(arguments.db, timeout=10, isolation_level=None)
    clients = {}

    def client_of(login_id):
        if login_id not in clients:
            clients[login_id] = login(arguments.base, login_id, users[login_id])
        return clients[login_id]

    def one(sql, *values):
        row = database.execute(sql, values).fetchone()
        return row[0] if row else None

    def page(login_id, path):
        status_code, _, page_html = client_of(login_id).get(path)
        return status_code, without_phrase_markup(page_html)

    def post(login_id, path, values):
        _, _, page_html = client_of(login_id).get(path)
        if not csrf(page_html):
            _, _, page_html = client_of(login_id).get("/index.php")
        status_code, location, response_html = client_of(login_id).post(path, dict(values, csrf_token=csrf(page_html), request_key=os.urandom(16).hex()))
        if location:
            status_code, _, response_html = client_of(login_id).get(location)
        return status_code, location, without_phrase_markup(response_html)

    def sheet_values(values):
        return {"f[%s]" % code: value for code, value in values.items()}

    def latest_sheet_id(login_id):
        return one("SELECT MAX(id) FROM tanka_sheets WHERE user_id = ?", users[login_id]["id"])

    def download(login_id, sheet_id):
        status_code, _, _ = client_of(login_id).get("/reflection/download.php?id=%d" % sheet_id)
        return status_code, client_of(login_id).last_raw

    def field_id(code):
        return one("SELECT id FROM tanka_fields WHERE code = ? AND department_id IS NULL", code)

    def field_setting(code, **changes):
        row = database.execute("SELECT label, field_type, is_input, is_required, is_carry, placeholder, help_text, max_length FROM tanka_fields WHERE id = ?", (field_id(code),)).fetchone()
        setting = {"label": row[0], "field_type": row[1], "placeholder": row[5], "help_text": row[6], "max_length": str(row[7] or 400)}
        for flag_name, flag_value in zip(("is_input", "is_required", "is_carry"), row[2:5]):
            if flag_value:
                setting[flag_name] = "1"
        for name, value in changes.items():
            if value is None:
                setting.pop(name, None)
            else:
                setting[name] = value
        return setting

    def hidden_words_in(page_html):
        return [word for word in HIDDEN_WORDS if word in page_html]

    # ================================================================ 本人が書く
    section("G-29", "業務の振り返り: 本人が書いて保存・提出する（2．アピールポイントだけ）")
    _, home_html = page("ippan_a1", "/index.php")
    check("メニューに「業務の振り返り」が出る", "/reflection/index.php" in home_html and "業務の振り返り" in home_html)
    status_code, list_html = page("ippan_a1", "/reflection/index.php")
    check("一覧が開き、振り返りがまだ無いと出る。使い道を単価に触れずに書く", status_code == 200 and "振り返りはまだありません" in list_html
          and "振り返りは、業務の評価、お客様への業務の説明・提案の資料の作成に使います。" in list_html, status_code)
    status_code, new_html = page("ippan_a1", "/reflection/edit.php?new=1")
    check("新しい振り返り: ①②③ の 3 つの欄だけが出て、例が薄く出る", status_code == 200
          and re.findall(r'name="f\[([a-z_0-9]+)\]"', new_html) == ["appeal_skill", "appeal_contribution", "appeal_future"]
          and 'placeholder="例：〇〇言語を用い、設計から製造・テストまで一貫して対応可能。"' in new_html, re.findall(r'name="f\[([a-z_0-9]+)\]"', new_html))
    check("前回が無いときは、前回の案内を出さない", "前回の振り返りの内容" not in new_html)
    post("ippan_a1", "/reflection/edit.php?new=1", dict(sheet_values({"appeal_skill": "書きかけ"}), action="save"))
    first_sheet_id = latest_sheet_id("ippan_a1")
    check("必須の欄が空でも、下書きは保存できる", first_sheet_id is not None and one("SELECT status FROM tanka_sheets WHERE id = ?", first_sheet_id) == "draft")
    check("中身は暗号化して持つ", one("SELECT data_enc FROM tanka_sheets WHERE id = ?", first_sheet_id).startswith("v1:") and "書きかけ" not in one("SELECT data_enc FROM tanka_sheets WHERE id = ?", first_sheet_id))
    edit_path = "/reflection/edit.php?id=%d" % first_sheet_id
    _, _, refused_html = post("ippan_a1", edit_path, dict(sheet_values({"appeal_skill": "書きかけ"}), sheet_id=str(first_sheet_id), action="submit"))
    check("提出のときは、必須の欄が空なら断る", "「② 業務への貢献・実績」を入れてください" in refused_html and one("SELECT status FROM tanka_sheets WHERE id = ?", first_sheet_id) == "draft")
    for bad_name, bad_values, expected_text in (("長すぎる文", {"appeal_skill": "あ" * 401}, "400 文字"), ("文字でない値（配列）", {"appeal_skill": None}, "値が正しくありません")):
        form_values = dict(sheet_values(FULL_VALUES), sheet_id=str(first_sheet_id), action="save")
        for code, value in bad_values.items():
            if value is None:
                form_values.pop("f[%s]" % code)
                form_values["f[%s][]" % code] = "x"
            else:
                form_values["f[%s]" % code] = value
        _, _, refused_html = post("ippan_a1", edit_path, form_values)
        check("%sは保存しない" % bad_name, expected_text in refused_html, re.findall(r'flash-error" role="alert">([^<]*)', refused_html)[:2])
    post("ippan_a1", edit_path, dict(sheet_values(FULL_VALUES), sheet_id=str(first_sheet_id), action="submit"))
    check("すべて書いて提出できる", one("SELECT status FROM tanka_sheets WHERE id = ?", first_sheet_id) == "submitted" and one("SELECT submitted_at FROM tanka_sheets WHERE id = ?", first_sheet_id) is not None)
    first_submitted_at = one("SELECT submitted_at FROM tanka_sheets WHERE id = ?", first_sheet_id)
    post("ippan_a1", edit_path, dict(sheet_values(dict(FULL_VALUES, appeal_contribution="障害の調査を早め、手順を資料にした。")), sheet_id=str(first_sheet_id), action="submit"))
    check("提出したあとも直して提出でき、提出した日時は最初のまま", one("SELECT submitted_at FROM tanka_sheets WHERE id = ?", first_sheet_id) == first_submitted_at
          and one("SELECT COUNT(*) FROM tanka_sheet_history WHERE sheet_id = ? AND action = 'submit'", first_sheet_id) == 2)

    # ================================================================ 一般職の画面に出さない言葉
    section("G-29", "業務の振り返り: 一般職・課長代理の画面に「単価」「申請書」を出さない")
    for login_id, path in (("ippan_a1", "/index.php"), ("ippan_a1", "/reflection/index.php"), ("ippan_a1", "/reflection/edit.php?new=1"), ("ippan_a1", edit_path),
                           ("dairi_a", "/reflection/index.php"), ("dairi_a", edit_path)):
        check("%s の %s に出さない" % (login_id, path), not hidden_words_in(page(login_id, path)[1]), hidden_words_in(page(login_id, path)[1]))
    _, boss_html = page("kacho_a", edit_path)
    check("課長の画面にだけ、単価改定申請書の Excel を受け取るボタンが出る", "/reflection/download.php?id=%d" % first_sheet_id in boss_html and "単価改定申請書の Excel" in boss_html)

    # ================================================================ 見られる人
    section("G-29", "業務の振り返り: 見られる人（目標管理と同じ。下書きは本人だけ。Excel は課長だけ）")
    post("ippan_a1", "/reflection/edit.php?new=1", dict(sheet_values({"appeal_skill": "下書き"}), action="save"))
    draft_sheet_id = latest_sheet_id("ippan_a1")
    for login_id, expected_view, expected_download in (("kacho_a", 200, 200), ("dairi_a", 200, 404), ("ippan_a1", 200, 404), ("leader_a", 404, 404),
                                                       ("ippan_a2", 404, 404), ("kacho_b", 404, 404), ("admin01", 404, 404), ("hosa01", 404, 404)):
        check("提出済みの振り返り: %s は %d" % (login_id, expected_view), page(login_id, edit_path)[0] == expected_view)
        check("様式の Excel: %s は %d" % (login_id, expected_download), download(login_id, first_sheet_id)[0] == expected_download)
    check("下書きは課長も見られない（404）", page("kacho_a", "/reflection/edit.php?id=%d" % draft_sheet_id)[0] == 404)
    check("無い振り返りは 404", page("ippan_a1", "/reflection/edit.php?id=99999999")[0] == 404)
    check("課長・課長代理の返事の欄は「振り返りへの返事」（良かったところ・次に期待すること）で、月次報告の注意（報告の確認・客先名）は出ない",
          '<option value="reflection_reply"' in boss_html and '<option value="instruction"' not in boss_html and "良かったところ（具体的に）" in boss_html
          and "報告に書かれた内容の確認" not in boss_html and 'class="field-warning"' not in boss_html)
    check("課長の画面は読むだけ（入力の欄が無い）", 'name="f[appeal_skill]"' not in boss_html and "障害の調査を早め、手順を資料にした。" in boss_html)
    status_code, _, _ = post("kacho_a", edit_path, dict(sheet_values(FULL_VALUES), sheet_id=str(first_sheet_id), action="save"))
    check("課長は振り返りを書き換えられない（403）", status_code == 403, status_code)

    # ================================================================ 返事
    section("G-29", "業務の振り返り: 返事をしていない振り返りをホームに出す")
    awaiting_text = "まだ返事をしていない業務の振り返りがあります（1 件）"
    check("課長のホームに、返事をしていない振り返りの数が出る", awaiting_text in page("kacho_a", "/index.php")[1])
    check("課長代理のホームにも出る", awaiting_text in page("dairi_a", "/index.php")[1])
    check("ほかの課の課長には出ない", "まだ返事をしていない業務の振り返り" not in page("kacho_b", "/index.php")[1])
    _, boss_list_html = page("kacho_a", "/reflection/index.php")
    check("課長の一覧に、課の人の提出済みの振り返りが「返事をしていない」で出る（下書きは出ない）", ("/reflection/edit.php?id=%d" % first_sheet_id) in boss_list_html
          and ("/reflection/edit.php?id=%d" % draft_sheet_id) not in boss_list_html and "返事をしていない" in boss_list_html)
    check("返事が無いあいだ、本人には「まだ返事はありません」", "まだ返事はありません" in page("ippan_a1", edit_path)[1])

    # ================================================================ コメント
    section("G-29", "業務の振り返り: コメント（型・困った書き込みを止める・直さない）")
    post("kacho_a", edit_path, {"sheet_id": str(first_sheet_id), "action": "comment", "comment_form": "reflection_reply", "parts[good]": "手順を資料にした点が良かったです。", "parts[next]": "次は資料をチームで見直してください。"})
    head_comment_id = one("SELECT MAX(id) FROM tanka_sheet_comments WHERE sheet_id = ? AND parent_id IS NULL", first_sheet_id)
    check("課長は「振り返りへの返事」の型（良かったところ・次に期待すること）で返事できる（暗号化して持つ）", head_comment_id is not None and one("SELECT body_enc FROM tanka_sheet_comments WHERE id = ?", head_comment_id).startswith("v1:"))
    check("返事をすると、ホームの数から消える", "まだ返事をしていない業務の振り返り" not in page("kacho_a", "/index.php")[1])
    check("本人の一覧に「返事あり」と出る", "返事あり" in page("ippan_a1", "/reflection/index.php")[1] and "返事済み" in page("kacho_a", "/reflection/index.php")[1])
    comment_count = one("SELECT COUNT(*) FROM tanka_sheet_comments WHERE sheet_id = ?", first_sheet_id)
    _, _, refused_html = post("dairi_a", edit_path, {"sheet_id": str(first_sheet_id), "action": "comment", "comment_form": "reflection_reply",
                                                     "parts[good]": "何度言ったら分かるんですか", "parts[next]": "y"})
    check("困った書き込みは送れず、説明を出す", one("SELECT COUNT(*) FROM tanka_sheet_comments WHERE sheet_id = ?", first_sheet_id) == comment_count
          and "それはシステム禁止事項に該当します" in refused_html and one("SELECT SUM(count) FROM conduct_block_counts WHERE place_code = 'tanka_comment'") == 1)
    _, _, refused_html = post("kacho_a", edit_path, {"sheet_id": str(first_sheet_id), "action": "comment", "comment_form": "reflection_reply", "parts[good]": "x", "parts[next]": ""})
    check("型の欄が空なら送らない", "を入れてください" in refused_html and one("SELECT COUNT(*) FROM tanka_sheet_comments WHERE sheet_id = ?", first_sheet_id) == comment_count)
    post("ippan_a1", edit_path, {"sheet_id": str(first_sheet_id), "action": "reply", "parent_id": str(head_comment_id), "comment_form": "done", "parts[what]": "書き直しました"})
    check("本人は返信の型で返信できる", one("SELECT COUNT(*) FROM tanka_sheet_comments WHERE parent_id = ?", head_comment_id) == 1)
    _, owner_view = page("ippan_a1", edit_path)
    check("返信は親のコメントの下に出る", owner_view.index("手順を資料にした点が良かったです。") < owner_view.index("書き直しました"))
    for refusal_name, login_id, values, expected_status in (
            ("本人は新しいコメントを始められない", "ippan_a1", {"action": "comment", "comment_form": "done", "parts[what]": "x"}, 403),
            ("本人は上司の型を使えない", "ippan_a1", {"action": "reply", "parent_id": str(head_comment_id), "comment_form": "instruction", "parts[fact]": "x"}, 400),
            ("型の欄を配列でなく送ったら断る", "kacho_a", {"action": "comment", "comment_form": "reflection_reply", "parts": "x"}, 400),
            ("課長は月次報告の型を使えない", "kacho_a", {"action": "comment", "comment_form": "instruction", "parts[fact]": "x"}, 400),
            ("無いコメントには返信できない", "kacho_a", {"action": "reply", "parent_id": "99999999", "comment_form": "reflection_reply", "parts[good]": "x", "parts[next]": "y"}, 404),
            ("知らない操作は断る", "ippan_a1", {"action": "unknown"}, 403)):
        status_code, _, _ = post(login_id, edit_path, dict(values, sheet_id=str(first_sheet_id)))
        check("コメント: %s（%d）" % (refusal_name, expected_status), status_code == expected_status, status_code)
    check("新しい振り返りには、保存・提出・写すのほかは送れない（403）", post("ippan_a1", "/reflection/edit.php?new=1", {"action": "delete"})[0] == 403)

    # ================================================================ xlsx（課長だけ）
    section("G-29", "業務の振り返り: 様式の Excel（単価改定申請書。課長だけ）")
    status_code, xlsx_bytes = download("kacho_a", first_sheet_id)
    cells, merges, workbook_xml = sheet_cells(xlsx_bytes)
    check("「2．」の欄に振り返りの文、技術者名に本人の名前が入る", status_code == 200 and cells.get("B5") == "A一般1" and cells.get("A11") == FULL_VALUES["appeal_skill"]
          and cells.get("A13") == "障害の調査を早め、手順を資料にした。" and cells.get("A15") == FULL_VALUES["appeal_future"], {key: cells.get(key) for key in ("B5", "A11", "A13")})
    check("「1．」の単価などは、様式のまま（システムでは入れない）", "万円" in cells.get("B6", "") and "万円" in cells.get("D6", "") and "記入してください" in cells.get("D5", ""),
          {key: cells.get(key) for key in ("B6", "D6", "D5")})
    check("様式の決まった文（単価改定のお願い・注記）はそのまま", "契約単価の改定をご検討くださいますよう" in cells.get("A17", "") and "例文は参考です" in cells.get("A20", ""))
    check("課長が受け取ったことを更新の履歴に残す（本人には「課長が資料に使った」と出す）",
          one("SELECT COUNT(*) FROM tanka_sheet_history WHERE sheet_id = ? AND action = 'download'", first_sheet_id) >= 1 and "課長が資料に使った" in page("ippan_a1", edit_path)[1])
    mobile_client = client_of("kacho_a")
    pc_user_agent = mobile_client.headers["User-Agent"]
    mobile_client.headers["User-Agent"] = "Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 test"
    try:
        check("スマホからは受け取れない（403）", mobile_client.get("/reflection/download.php?id=%d" % first_sheet_id)[0] == 403)
    finally:
        mobile_client.headers["User-Agent"] = pc_user_agent

    # ================================================================ 項目マスタ
    section("G-29", "業務の振り返り: 項目マスタ（管理する人）")
    for login_id, path, expected_status in (("ippan_a1", "/reflection/fields.php?dept=common", 403), ("kacho_a", "/reflection/fields.php?dept=common", 403),
                                            ("admin01", "/reflection/fields.php?dept=common", 200), ("kacho_a", "/reflection/fields.php?dept=%d" % department_a_id, 200),
                                            ("kacho_b", "/reflection/fields.php?dept=%d" % department_a_id, 403), ("admin01", "/reflection/fields.php?dept=99999999", 404)):
        check("項目マスタ: %s が %s を開くと %d" % (login_id, path, expected_status), page(login_id, path)[0] == expected_status)
    check("管理者の一覧に、共通項目の項目マスタの入口が出る", "/reflection/fields.php?dept=common" in page("admin01", "/reflection/index.php")[1])
    check("提出された振り返りが無い課の課長には、そう出る", "提出された振り返りはありません" in page("kacho_b", "/reflection/index.php")[1])
    template_xml = zipfile.ZipFile(os.path.join(test_dir, "..", "..", "app", "templates", "tanka_request.xlsx")).read("xl/worksheets/sheet1.xml").decode("utf-8")
    check("様式の最後の行は、追加の項目（22 行目から）より上（追加の項目は最後に足す）", max(int(row) for row in re.findall(r'<row r="(\d+)"', template_xml)) < 22)
    check("一覧に、変えられる区分の項目マスタの入口が出る", "/reflection/fields.php?dept=%d" % department_a_id in page("kacho_a", "/reflection/index.php")[1]
          and "/reflection/fields.php?dept=common" not in page("kacho_a", "/reflection/index.php")[1] and "/reflection/fields.php" not in page("ippan_a1", "/reflection/index.php")[1])

    section("G-29", "業務の振り返り: 項目マスタ（入力する／しない・必須）")
    common_path = "/reflection/fields.php?dept=common"
    post("admin01", common_path, dict(field_setting("appeal_future", is_input=None, is_required=None), action="update", field_id=str(field_id("appeal_future"))))
    check("「入力しない」にできる", one("SELECT is_input FROM tanka_fields WHERE id = ?", field_id("appeal_future")) == 0)
    _, new_html = page("ippan_a1", "/reflection/edit.php?new=1")
    check("入力しない欄は、入力の画面に出ない", 'name="f[appeal_future]"' not in new_html and 'name="f[appeal_skill]"' in new_html)
    post("ippan_a1", edit_path, dict(sheet_values(FULL_VALUES), sheet_id=str(first_sheet_id), action="submit"))
    check("入力しない欄の値は、保存のときに消え、Excel では空欄", sheet_cells(download("kacho_a", first_sheet_id)[1])[0].get("A15") in (None, ""))
    _, _, refused_html = post("admin01", common_path, dict(field_setting("appeal_future", is_required="1"), action="update", field_id=str(field_id("appeal_future"))))
    check("入力しない項目は必須にできない（書いた中身を戻す）", "入力しない項目は、必須にできません" in refused_html and "<details class=\"reflection-field-setting\" open>" in refused_html)
    post("admin01", common_path, dict(field_setting("appeal_future", is_input="1", is_required="1"), action="update", field_id=str(field_id("appeal_future"))))
    post("admin01", common_path, dict(field_setting("appeal_skill", is_required=None), action="update", field_id=str(field_id("appeal_skill"))))
    post("ippan_a1", "/reflection/edit.php?new=1", dict(sheet_values(dict(FULL_VALUES, appeal_skill="")), action="submit"))
    check("必須を外した欄は、空でも提出できる", one("SELECT status FROM tanka_sheets WHERE id = ?", latest_sheet_id("ippan_a1")) == "submitted")
    post("admin01", common_path, dict(field_setting("appeal_skill", is_required="1"), action="update", field_id=str(field_id("appeal_skill"))))
    check("項目マスタの変更を記録に残す", one("SELECT COUNT(*) FROM access_logs WHERE target LIKE 'reflection_field:%:update'") >= 3)

    section("G-29", "業務の振り返り: 項目マスタ（足す・無効・並び順・誤り。数の種類は無い）")
    new_field = {"label": "担当業務", "field_type": "text", "is_input": "1", "is_carry": "1", "placeholder": "", "help_text": "いま担当している業務を書きます。", "max_length": "60"}
    post("admin01", common_path, dict(new_field, action="add"))
    work_field_id = one("SELECT id FROM tanka_fields WHERE label = '担当業務'")
    check("共通項目を足せる（前回から写せる）", work_field_id is not None and one("SELECT is_carry FROM tanka_fields WHERE id = ?", work_field_id) == 1)
    work_code = one("SELECT code FROM tanka_fields WHERE id = ?", work_field_id)
    post("admin01", common_path, {"label": "振り返りの期間（いつから）", "field_type": "month", "is_input": "1", "max_length": "400", "action": "add"})
    post("admin01", common_path, {"label": "面談の日", "field_type": "date", "is_input": "1", "max_length": "400", "action": "add"})
    month_code = one("SELECT code FROM tanka_fields WHERE label = '振り返りの期間（いつから）'")
    date_code = one("SELECT code FROM tanka_fields WHERE label = '面談の日'")
    department_path = "/reflection/fields.php?dept=%d" % department_a_id
    post("kacho_a", department_path, {"label": "課の確認事項", "field_type": "textarea", "is_input": "1", "max_length": "50", "action": "add"})
    department_code = one("SELECT code FROM tanka_fields WHERE label = '課の確認事項' AND department_id = ?", department_a_id)
    department_field_id = one("SELECT id FROM tanka_fields WHERE code = ?", department_code)
    check("課長は課別項目を足せる", department_code is not None)
    _, a_new_html = page("ippan_a1", "/reflection/edit.php?new=1")
    _, b_new_html = page("ippan_b1", "/reflection/edit.php?new=1")
    check("足した共通項目は全員に、課別項目はその課の人にだけ出る（年月・日付の入力の欄）", 'name="f[%s]"' % work_code in a_new_html and 'name="f[%s]"' % work_code in b_new_html
          and 'name="f[%s]"' % department_code in a_new_html and 'name="f[%s]"' % department_code not in b_new_html
          and 'name="f[%s]" type="month"' % month_code in a_new_html and 'name="f[%s]" type="date"' % date_code in a_new_html)
    check("欄の説明は、入力の欄の下に出す", "いま担当している業務を書きます。" in a_new_html)
    for bad_name, bad_values, expected_text in (("ありえない年月", {month_code: "2027-13"}, "年月を選んでください"), ("ありえない日付", {date_code: "2027-02-30"}, "日付を選んでください")):
        _, _, refused_html = post("ippan_a1", "/reflection/edit.php?new=1", dict(sheet_values(dict(FULL_VALUES, **bad_values)), action="save"))
        check("%sは保存しない" % bad_name, expected_text in refused_html)
    post("ippan_a1", "/reflection/edit.php?new=1", dict(sheet_values(dict(FULL_VALUES, **{work_code: "在庫管理システムの保守", month_code: "2026-04", date_code: "2026-11-30", department_code: "確認済み"})), action="submit"))
    extra_sheet_id = latest_sheet_id("ippan_a1")
    cells, merges, workbook_xml = sheet_cells(download("kacho_a", extra_sheet_id)[1])
    check("足した項目は、Excel の様式の下の「追加の項目」に入る（値は B〜D をつなぐ。年月・日付は日本語の書き方）",
          cells.get("A22") == "4．追加の項目" and cells.get("A23") == "担当業務" and cells.get("B23") == "在庫管理システムの保守" and cells.get("B24") == "2026年4月"
          and cells.get("B25") == "2026年11月30日" and cells.get("A26") == "課の確認事項" and "B23:D23" in merges and "$D$26" in workbook_xml,
          {key: cells.get(key) for key in ("A22", "A23", "B23", "B24", "B25", "A26")})
    _, view_html = page("kacho_a", "/reflection/edit.php?id=%d" % extra_sheet_id)
    check("課長の画面でも、年月・日付は日本語の書き方で出る", "2026年4月" in view_html and "2026年11月30日" in view_html)
    for bad_name, bad_values, expected_text in (
            ("表示名が空", {"label": ""}, "表示名を入れてください"),
            ("数の種類（金額の欄を作らせない）", {"field_type": "number"}, "種類を選んでください"),
            ("長さの上限が数でない", {"max_length": "abc"}, "長さの上限は 1〜2000 の数で入れてください"),
            ("長さの上限が大きすぎる", {"max_length": "3000"}, "長さの上限は 1〜2000 の数で入れてください")):
        _, _, refused_html = post("admin01", common_path, dict(new_field, action="add", **bad_values))
        check("項目を足す: %sなら足さない" % bad_name, expected_text in refused_html and one("SELECT COUNT(*) FROM tanka_fields WHERE label = '担当業務'") == 1)
    post("admin01", common_path, {"action": "deactivate", "field_id": str(work_field_id)})
    check("足した項目は無効にでき、画面に出なくなる", 'name="f[%s]"' % work_code not in page("ippan_a1", "/reflection/edit.php?new=1")[1])
    post("admin01", common_path, {"action": "activate", "field_id": str(work_field_id)})
    check("無効にした項目は、有効に戻せる", one("SELECT is_active FROM tanka_fields WHERE id = ?", work_field_id) == 1)
    status_code, _, _ = post("admin01", common_path, {"action": "deactivate", "field_id": str(field_id("appeal_skill"))})
    check("はじめからある欄は無効にできない（400）", status_code == 400 and one("SELECT is_active FROM tanka_fields WHERE id = ?", field_id("appeal_skill")) == 1, status_code)
    check("はじめからある欄は種類を変えられない", "（はじめからある欄は変えられません）" in page("admin01", common_path)[1])
    order_before = [row[0] for row in database.execute("SELECT code FROM tanka_fields WHERE department_id IS NULL ORDER BY sort_order, id")]
    post("admin01", common_path, {"action": "up", "field_id": str(field_id("appeal_contribution"))})
    order_after = [row[0] for row in database.execute("SELECT code FROM tanka_fields WHERE department_id IS NULL ORDER BY sort_order, id")]
    check("並び順を 1 つ上に動かせる", order_after.index("appeal_contribution") == order_before.index("appeal_contribution") - 1, order_after[:4])
    post("admin01", common_path, {"action": "down", "field_id": str(field_id("appeal_contribution"))})
    check("1 つ下に戻せる", [row[0] for row in database.execute("SELECT code FROM tanka_fields WHERE department_id IS NULL ORDER BY sort_order, id")] == order_before)
    _, _, top_html = post("admin01", common_path, {"action": "up", "field_id": str(field_id("appeal_skill"))})
    check("いちばん上はそれ以上動かせないと出す", "これ以上動かせません" in top_html)
    database.execute("UPDATE tanka_fields SET sort_order = 500 WHERE id IN (?, ?)", (work_field_id, field_id("appeal_future")))
    post("admin01", common_path, {"action": "up", "field_id": str(max(work_field_id, field_id("appeal_future")))})
    check("並び順が同じ項目どうしでも入れ替えられる", one("SELECT sort_order FROM tanka_fields WHERE id = ?", work_field_id) != one("SELECT sort_order FROM tanka_fields WHERE id = ?", field_id("appeal_future")))
    status_code, _, _ = post("admin01", common_path, {"action": "unknown"})
    check("項目マスタ: 知らない操作は断る（400）", status_code == 400, status_code)
    status_code, _, _ = post("admin01", common_path, {"action": "update", "field_id": str(department_field_id), "label": "x", "field_type": "text"})
    check("項目マスタ: ほかの区分の項目は変えられない（404）", status_code == 404, status_code)
    for extra_number in range(30):
        database.execute("INSERT INTO tanka_fields (department_id, code, label, field_type, created_at, updated_at) VALUES (?, ?, 'x', 'text', 'x', 'x')", (department_a_id, "limit%d" % extra_number))
    status_code, _, _ = post("kacho_a", department_path, {"label": "上限を超える項目", "field_type": "text", "is_input": "1", "max_length": "10", "action": "add"})
    check("項目は区分ごとに 30 までしか足せない（400）", status_code == 400, status_code)
    database.execute("DELETE FROM tanka_fields WHERE code LIKE 'limit%'")

    # ================================================================ 前回の内容・下書きを消す
    section("G-29", "業務の振り返り: 前回の内容を見て写す・下書きを消す")
    _, new_html = page("ippan_a1", "/reflection/edit.php?new=1")
    check("前回の内容を、欄ごとに「前回」として出す（コピーして貼り付けられる）", '<span class="tag">前回</span> 在庫管理システムの保守' in new_html and 'value="copy_previous"' in new_html)
    _, _, copied_html = post("ippan_a1", "/reflection/edit.php?new=1", dict(sheet_values({"appeal_skill": "書きかけ"}), action="copy_previous"))
    sheet_count = one("SELECT COUNT(*) FROM tanka_sheets WHERE user_id = ?", users["ippan_a1"]["id"])
    check("「前回の内容を写す」で、写せる欄（担当業務）だけを写し、書きかけの欄は残す（保存はしない）",
          'name="f[%s]" type="text" maxlength="60" value="在庫管理システムの保守"' % work_code in copied_html and ">書きかけ</textarea>" in copied_html
          and ">" + FULL_VALUES["appeal_contribution"] + "</textarea>" not in copied_html and one("SELECT COUNT(*) FROM tanka_sheets WHERE user_id = ?", users["ippan_a1"]["id"]) == sheet_count)
    post("admin01", common_path, {"label": "担当業務", "field_type": "text", "is_input": "1", "max_length": "60", "action": "update", "field_id": str(work_field_id)})   # 写せるを外す
    _, new_html = page("ippan_a1", "/reflection/edit.php?new=1")
    check("写せる欄が無ければ、前回のラベルだけを出して、写すボタンは出さない", "前回の振り返りの内容" in new_html and 'value="copy_previous"' not in new_html)
    status_code, _, _ = post("ippan_a2", "/reflection/edit.php?new=1", {"action": "copy_previous"})
    check("前回が無い人は写せない（400）", status_code == 400, status_code)
    post("ippan_a1", "/reflection/edit.php?id=%d" % draft_sheet_id, {"sheet_id": str(draft_sheet_id), "action": "delete"})
    check("下書きは消せる", one("SELECT COUNT(*) FROM tanka_sheets WHERE id = ?", draft_sheet_id) == 0)
    status_code, _, _ = post("ippan_a1", edit_path, {"sheet_id": str(first_sheet_id), "action": "delete"})
    check("提出した振り返りは消せない（400）", status_code == 400 and one("SELECT COUNT(*) FROM tanka_sheets WHERE id = ?", first_sheet_id) == 1, status_code)

    section("G-29", "業務の振り返り: 読めない振り返り")
    database.execute("UPDATE tanka_sheets SET data_enc = 'v1:broken' WHERE id = ?", (extra_sheet_id,))
    check("読めない振り返りは、そう出す", "この振り返りは読めません" in page("ippan_a1", "/reflection/edit.php?id=%d" % extra_sheet_id)[1])
    status_code, _, _ = post("ippan_a1", "/reflection/edit.php?id=%d" % extra_sheet_id, dict(sheet_values(FULL_VALUES), sheet_id=str(extra_sheet_id), action="save"))
    check("読めない振り返りは上書きしない（409）", status_code == 409, status_code)
    check("読めない振り返りの Excel は作らない（500）", download("kacho_a", extra_sheet_id)[0] == 500)
    return summary()


if __name__ == "__main__":
    sys.exit(main())

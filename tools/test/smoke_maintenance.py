#!/usr/bin/env python3
"""本番のデータの保守 第 1 段: 調べる入口（G-28・K-079。ローカル検証環境専用。dev_seed.php の直後に実行する）。

- 処理の誤り（500）のエラーの画面に、お問い合わせ番号を出し、エラーの記録（error_events）に残す
- 記録に、URL の ? のあと・関数の引数・報告の中身を残さない
- エラーの記録の画面（番号で開く・一覧・CSV）とシステムの状態の画面は、管理者と補佐（開発担当）だけ
- 要望・依頼にお問い合わせ番号を付けられる（形の違う番号は断る）

    php tools/test/dev_seed.php --yes
    python3 tools/test/smoke_maintenance.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
"""
import argparse
import json
import os
import re
import sqlite3
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from lib_http import check, csrf, login, section, summary, without_phrase_markup  # noqa: E402

CODE_PATTERN = r"E-\d{4}-[A-HJKMNP-Z2-9]{4}"


def main():
    argument_parser = argparse.ArgumentParser()
    argument_parser.add_argument("--base", default="http://127.0.0.1:8000")
    argument_parser.add_argument("--db", required=True)
    arguments = argument_parser.parse_args()
    test_dir = os.path.dirname(os.path.abspath(__file__))
    users = json.load(open(os.path.join(test_dir, "output_dev_users.json"), encoding="utf-8"))["users"]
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
        return client_of(login_id).post(path, dict(values, csrf_token=csrf(page_html), request_key=os.urandom(16).hex()))

    def create_request(login_id, title_text, inquiry_code=""):
        _, location, page_html = post(login_id, "/requests/index.php", {
            "action": "create", "kind": "bug", "title": title_text, "body": title_text + " の内容", "screen_code": "system", "urgency": "normal", "inquiry_code": inquiry_code})
        found = re.search(r"id=(\d+)", location or "")
        return (int(found.group(1)) if found else 0), without_phrase_markup(page_html or "")

    database.execute("UPDATE users SET is_admin_deputy_lead = 1 WHERE id = ?", (users["hosa01"]["id"],))

    section("G-28", "処理の誤りのエラーの画面に、お問い合わせ番号を出す")
    # 限定の項目に読めない暗号文があると、限定を外す処理が途中で止まる（smoke_limits と同じ、本物の 500）
    restricted_field_id = one("SELECT id FROM report_fields WHERE code = 'client_recruiting'")
    database.execute("INSERT INTO report_records (user_id, period, created_at, updated_at) VALUES (?, '2026-10', '2026-11-01 00:00:00', '2026-11-01 00:00:00')", (users["ippan_a1"]["id"],))
    some_report_id = one("SELECT MAX(id) FROM report_records")
    check("限定の項目と報告がある（テストの前提）", restricted_field_id is not None and some_report_id is not None and one("SELECT confidentiality FROM report_fields WHERE id = ?", restricted_field_id) == "restricted")
    database.execute("INSERT INTO report_field_values (report_id, field_id, report_project_id, value_text, is_encrypted, has_warning, updated_at) VALUES (?, ?, 0, 'v1:xx', 1, 0, '2026-12-01 00:00:00')", (some_report_id, restricted_field_id))
    error_count_before = one("SELECT COUNT(*) FROM error_events")
    field_path = "/admin/field_edit.php?id=%d" % restricted_field_id
    status_code, _, raw_error_html = post("admin01", field_path + "&secret_word=himitsu", {
        "action": "save", "label": "客先の追加要員の募集", "field_type": "radio", "field_scope": "project", "confidentiality": "normal", "help_text": "", "placeholder": "", "show_when_field": "",
        "opt_code[0]": "heard", "opt_label[0]": "聞いている", "opt_active[0]": "1", "opt_code[1]": "not_heard", "opt_label[1]": "聞いていない", "opt_active[1]": "1"})
    error_html = without_phrase_markup(raw_error_html)
    found_code = re.search(r"お問い合わせ番号: <strong>(%s)</strong>" % CODE_PATTERN, error_html)
    check("読めない暗号文で 500 になり、エラーの画面にお問い合わせ番号が出る", status_code == 500 and found_code is not None, status_code)
    inquiry_code = found_code.group(1) if found_code else ""
    check("要望・依頼を出せない人（管理者）には、要望・依頼へのリンクを出さない", "/requests/index.php?inquiry=" not in error_html)
    # 確認者を兼ねる管理者（要望・依頼を出せる人）には、番号を入れた要望・依頼へのリンクが出る
    database.execute("INSERT INTO department_reviewers (department_id, user_id, is_final) SELECT id, ?, 0 FROM departments ORDER BY id LIMIT 1", (users["admin01"]["id"],))
    _, _, second_error_html = post("admin01", field_path, {
        "action": "save", "label": "客先の追加要員の募集", "field_type": "radio", "field_scope": "project", "confidentiality": "normal", "help_text": "", "placeholder": "", "show_when_field": "",
        "opt_code[0]": "heard", "opt_label[0]": "聞いている", "opt_active[0]": "1", "opt_code[1]": "not_heard", "opt_label[1]": "聞いていない", "opt_active[1]": "1"})
    second_code = re.search(r"お問い合わせ番号: <strong>(%s)</strong>" % CODE_PATTERN, without_phrase_markup(second_error_html))
    check("要望・依頼を出せる人には、番号を入れた要望・依頼へのリンクが出る（番号は毎回ちがう）",
          second_code is not None and second_code.group(1) != inquiry_code and ("/requests/index.php?inquiry=" + second_code.group(1)) in without_phrase_markup(second_error_html))
    database.execute("DELETE FROM department_reviewers WHERE user_id = ?", (users["admin01"]["id"],))
    check("エラーの画面に、エラーの文・場所を出さない", "app/lib" not in error_html and "Exception" not in error_html)
    event_row = database.execute("SELECT kind, request_method, request_path, user_id, error_class, location, trace_text, php_version FROM error_events WHERE inquiry_code = ?", (inquiry_code,)).fetchone()
    check("エラーの記録が増え、番号で見つかる", one("SELECT COUNT(*) FROM error_events") == error_count_before + 2 and event_row is not None)
    if event_row:
        check("記録に、種類・画面・利用者・場所・呼び出しの経路・PHP の版が入る",
              event_row[0] == "exception" and event_row[1] == "POST" and event_row[2].endswith("/admin/field_edit.php") and event_row[3] == users["admin01"]["id"]
              and event_row[4] != "" and re.match(r"app/.+:\d+$", event_row[5]) is not None and "()" in event_row[6] and event_row[7].startswith("8."), event_row)
        check("記録に、URL の ? のあとを残さない", "himitsu" not in "".join(str(value) for value in event_row))
        check("記録の場所に、サーバーのフォルダーの名前を出さない", ":\\" not in event_row[5] and not event_row[5].startswith("/") and ":\\" not in event_row[6])
    app_log_path = os.path.join(os.path.dirname(os.path.abspath(arguments.db)), "..", "logs", "app.log")
    if os.path.exists(app_log_path):
        check("app.log にも番号つきで残る", ("[" + inquiry_code + "]") in open(app_log_path, encoding="utf-8", errors="replace").read())
    database.execute("DELETE FROM report_field_values WHERE value_text = 'v1:xx'")
    database.execute("DELETE FROM report_records WHERE id = ?", (some_report_id,))

    section("G-28", "エラーの記録の画面")
    for login_id in ("ippan_a1", "kacho_a", "leader_a"):
        check("管理者・補佐（開発担当）でない人は開けない: " + login_id, page(login_id, "/admin/errors.php")[0] == 403 and page(login_id, "/admin/system.php")[0] == 403)
    for login_id in ("admin01", "hosa01"):
        status_code, list_html = page(login_id, "/admin/errors.php")
        check("一覧に番号が出る: " + login_id, status_code == 200 and inquiry_code in list_html, status_code)
    status_code, detail_html = page("hosa01", "/admin/errors.php?code=" + inquiry_code.lower())
    check("番号で 1 件を開ける（小文字でも）", status_code == 200 and "呼び出しの経路" in detail_html and "/admin/field_edit.php" in detail_html, status_code)
    check("形の違う番号は断る", page("hosa01", "/admin/errors.php?code=E-12-XYZ")[0] == 400)
    check("無い番号は見つからない", page("hosa01", "/admin/errors.php?code=E-0101-AAAA")[0] == 404)
    check("日数の決まり以外は断る", page("hosa01", "/admin/errors.php?days=5")[0] == 400)
    status_code, _, csv_text = client_of("admin01").get("/admin/errors.php?days=7&csv=1")
    check("CSV に出せる（社外秘の見出し・番号）", status_code == 200 and "社外秘" in csv_text and inquiry_code in csv_text, status_code)
    check("CSV の出力を記録に残す", one("SELECT COUNT(*) FROM access_logs WHERE target = 'export:error_events;days=7'") == 1)
    menu_html = page("hosa01", "/index.php")[1]
    check("メニューに「システムの状態」「エラーの記録」が出る（補佐（開発担当））", "/admin/system.php" in menu_html and "/admin/errors.php" in menu_html)
    database.execute("UPDATE users SET is_admin_deputy_lead = 0 WHERE id = ?", (users["hosa01"]["id"],))
    check("ふつうの補佐は開けない", page("hosa01", "/admin/errors.php")[0] == 403 and page("hosa01", "/admin/system.php")[0] == 403)
    check("ふつうの補佐のメニューには出ない", "/admin/errors.php" not in page("hosa01", "/index.php")[1])
    database.execute("UPDATE users SET is_admin_deputy_lead = 1 WHERE id = ?", (users["hosa01"]["id"],))

    section("G-28", "システムの状態の画面")
    status_code, system_html = page("admin01", "/admin/system.php")
    for label in ("上げてある版", "PHP の版", "PHP の拡張: pdo_sqlite", "PHP の拡張: openssl", "app の置き場所", "DB の大きさ", "最後のバックアップ", "セッションの置き場所", "1 日 1 回の後片付けの最後", "直近 7 日のエラー", "最後のログイン: admin01"):
        check("行がある: " + label, label in system_html)
    check("使っていない拡張（sodium）の行は出さない", "PHP の拡張: sodium" not in system_html)
    check("直近 7 日のエラーに、さっきの 1 件が数えられ、印が付く", re.search(r"直近 7 日のエラー</span><span>\d+ 件 <span class=\"tag tag-open\">確かめる</span>", system_html) is not None)
    check("画面にサーバーのフォルダーの名前を出さない", ":\\" not in system_html and "C:/" not in system_html)

    section("G-21", "管理のトップと DB の保守に運用中の版を出す")
    build_info_path = os.path.join(test_dir, "..", "..", "app", "build_info.php")
    saved_build_info = open(build_info_path, "rb").read() if os.path.exists(build_info_path) else None
    try:
        if saved_build_info is not None:
            os.remove(build_info_path)
        home_html = without_phrase_markup(page("admin01", "/admin/index.php")[1])
        check("一式の印が無い環境は「記録なし」と出す", "運用中の版</span><span>記録なし（一式の道具で上げた版ではありません" in home_html)
        with open(build_info_path, "w", encoding="utf-8", newline="\n") as build_info_file:
            build_info_file.write("<?php\nreturn ['commit' => 'abc1234', 'branch' => 'verify_branch', 'built_at' => '2026-12-03 10:00'];\n")
        expected_with_branch = "abc1234（verify_branch。一式を作った日時 2026-12-03 10:00）"
        for login_id in ("admin01", "hosa01"):
            home_html = without_phrase_markup(page(login_id, "/admin/index.php")[1])
            check("管理のトップに版・ブランチ・作った日時が出る: " + login_id, "運用中の版</span><span>" + expected_with_branch in home_html)
        database.execute("UPDATE users SET is_admin_deputy_lead = 0 WHERE id = ?", (users["hosa01"]["id"],))
        home_html = without_phrase_markup(page("hosa01", "/admin/index.php")[1])
        check("ふつうの補佐にも、版・ブランチ・日時を出す（K-086）", "運用中の版</span><span>" + expected_with_branch in home_html)
        database.execute("UPDATE users SET is_admin_deputy_lead = 1 WHERE id = ?", (users["hosa01"]["id"],))
        for login_id in ("kacho_a", "ippan_a1"):
            status_code, home_html = page(login_id, "/admin/index.php")
            check("管理者・補佐でない人には出さない: " + login_id, "abc1234" not in home_html and "運用中の版" not in home_html, status_code)
        maint_html = without_phrase_markup(page("admin01", "/admin/db_maint.php")[1])
        check("DB の保守の画面に版・ブランチ・作った日時が出る", "運用中の版: " + expected_with_branch in maint_html)
        system_html = without_phrase_markup(page("admin01", "/admin/system.php")[1])
        check("システムの状態の「上げてある版」も同じ文", "上げてある版</span><span>" + expected_with_branch in system_html)
        with open(build_info_path, "w", encoding="utf-8", newline="\n") as build_info_file:
            build_info_file.write("<?php\nreturn ['commit' => 'abc1234', 'built_at' => '2026-12-03 10:00'];\n")
        home_html = without_phrase_markup(page("admin01", "/admin/index.php")[1])
        check("記録にブランチが無い一式は、版と作った日時だけを出す",
              "運用中の版</span><span>abc1234（一式を作った日時 2026-12-03 10:00）" in home_html)
    finally:
        database.execute("UPDATE users SET is_admin_deputy_lead = 1 WHERE id = ?", (users["hosa01"]["id"],))
        os.remove(build_info_path) if os.path.exists(build_info_path) else None
        if saved_build_info is not None:
            with open(build_info_path, "wb") as build_info_file:
                build_info_file.write(saved_build_info)

    section("G-24", "要望・依頼のお問い合わせ番号")
    _, form_html = page("kacho_a", "/requests/index.php?inquiry=" + inquiry_code)
    check("エラーの画面から来たときは、番号が入っている", 'name="inquiry_code"' in form_html and ('value="%s"' % inquiry_code) in form_html)
    _, form_html = page("kacho_a", "/requests/index.php?inquiry=%3Cscript%3E")
    check("形の違う番号は入れておかない", 'id="request_inquiry_code" name="inquiry_code" type="text" maxlength="11" autocapitalize="characters" spellcheck="false" value=""' in form_html)
    request_id, refused_html = create_request("kacho_a", "番号の形が違う要望", "E-12-XYZ")
    check("形の違う番号は断る", request_id == 0 and "「E-」で始まる番号" in refused_html)
    request_id, _ = create_request("kacho_a", "番号つきの要望", inquiry_code.lower())
    check("番号を付けて出せる（大文字にそろえる）", request_id > 0 and one("SELECT inquiry_code FROM support_requests WHERE id = ?", request_id) == inquiry_code)
    _, view_html = page("hosa01", "/requests/view.php?id=%d" % request_id)
    check("補佐（開発担当）には、番号からエラーの記録へのリンクが出る", ("/admin/errors.php?code=" + inquiry_code) in view_html)
    _, view_html = page("kacho_a", "/requests/view.php?id=%d" % request_id)
    check("出した本人には番号だけが出る（リンクなし）", inquiry_code in view_html and "/admin/errors.php" not in view_html)

    section("G-28", "古い記録の後片付け")
    database.execute("UPDATE error_events SET created_at = '2000-01-01 00:00:00' WHERE inquiry_code = ?", (inquiry_code,))
    database.execute("DELETE FROM app_state WHERE name = 'housekeeping'")
    client_of("ippan_a1").get("/login.php")   # 1 日 1 回の後片付けは、ログインの画面を開いたときに動く
    check("90 日より古い記録は、1 日 1 回の後片付けで消える", one("SELECT COUNT(*) FROM error_events WHERE inquiry_code = ?", inquiry_code) == 0)
    database.execute("DELETE FROM error_events")
    check("エラーの記録の画面: 期間の中に無ければ、そう出る", "この期間のエラーはありません" in page("admin01", "/admin/errors.php")[1])
    admin_client = client_of("admin01")
    pc_user_agent = admin_client.headers["User-Agent"]
    admin_client.headers["User-Agent"] = "Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 test"
    try:
        status_code, _, _ = admin_client.get("/admin/errors.php?days=7&csv=1")
    finally:
        admin_client.headers["User-Agent"] = pc_user_agent
    check("エラーの記録の CSV は、スマホからは出さない（403）", status_code == 403, status_code)

    return summary()


if __name__ == "__main__":
    sys.exit(main())

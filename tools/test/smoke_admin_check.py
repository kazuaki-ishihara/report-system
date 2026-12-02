#!/usr/bin/env python3
"""管理のアカウントの点検（K-080。ローカル検証環境専用。dev_seed.php の直後に実行する）。

- 管理のアカウントを、本人のふだんのアカウントにひも付ける（管理者と補佐（開発担当）だけ。パスワードと理由が要る。前と後の両方に知らせる）
- 管理のアカウントにログインがあるたびに、ふだんのアカウントのホームに知らせる
- 点検の依頼（画面から・決まった間隔でシステムから）。答えのない依頼が 14 日を超えると、ほかの人のホームに出る
- 「心当たりがない」で管理のアカウントを凍結する（ほかに管理者がいなければ、ログインは止めずに今のログインを切る）

    php tools/test/dev_seed.php --yes
    python3 tools/test/smoke_admin_check.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
"""
import argparse
import json
import os
import re
import sqlite3
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from lib_http import Client, check, csrf, login, section, summary, without_phrase_markup  # noqa: E402


def main():
    argument_parser = argparse.ArgumentParser()
    argument_parser.add_argument("--base", default="http://127.0.0.1:8000")
    argument_parser.add_argument("--db", required=True)
    arguments = argument_parser.parse_args()
    test_dir = os.path.dirname(os.path.abspath(__file__))
    users = json.load(open(os.path.join(test_dir, "output_dev_users.json"), encoding="utf-8"))["users"]
    database = sqlite3.connect(arguments.db, timeout=10, isolation_level=None)
    clients = {}

    def uid(login_id):
        return users[login_id]["id"]

    def client_of(login_id, fresh=False):
        if fresh or login_id not in clients:
            clients[login_id] = login(arguments.base, login_id, users[login_id])
        return clients[login_id]

    def one(sql, *values):
        row = database.execute(sql, values).fetchone()
        return row[0] if row else None

    def page(login_id, path):
        status_code, _, page_html = client_of(login_id).get(path)
        return status_code, without_phrase_markup(page_html)

    def post(login_id, path, values, get_path=None):
        _, _, page_html = client_of(login_id).get(get_path or path)
        if not csrf(page_html):
            _, _, page_html = client_of(login_id).get("/index.php")
        return client_of(login_id).post(path, dict(values, csrf_token=csrf(page_html), request_key=os.urandom(16).hex()))

    def link(operator, admin_login, personal_login, password=None, reason="本人のふだんのアカウント"):
        return post(operator, "/admin/user_edit.php?id=%d" % uid(admin_login), {
            "action": "personal_link", "personal_user_id": "" if personal_login is None else str(uid(personal_login)) if isinstance(personal_login, str) else str(personal_login),
            "reason": reason, "operator_password": users[operator]["password"] if password is None else password})

    def notice_count(personal_login, kind=None, is_open=True):
        return one("SELECT COUNT(*) FROM admin_account_notices WHERE personal_user_id = ?" + (" AND kind = '%s'" % kind if kind else "")
                   + (" AND acknowledged_at IS NULL AND reported_at IS NULL" if is_open else ""), uid(personal_login))

    def personal_of(admin_login):
        return one("SELECT personal_user_id FROM users WHERE id = ?", uid(admin_login))

    database.execute("UPDATE users SET is_admin_deputy_lead = 1 WHERE id = ?", (uid("hosa01"),))
    names = {login_id: one("SELECT display_name FROM users WHERE id = ?", uid(login_id)) for login_id in users}

    section("G-14", "管理のアカウントを、ふだんのアカウントにひも付ける")
    _, edit_html = page("hosa01", "/admin/user_edit.php?id=%d" % uid("admin01"))
    options = re.search(r'<select id="personal_user_id".*?</select>', edit_html, re.S)
    check("管理のアカウントの編集に、ふだんのアカウントの欄が出る", 'id="personal-account"' in edit_html and options is not None)
    check("選べるのは、管理者・補佐でない人だけ（管理のアカウントは選べない）",
          options is not None and 'value="%d"' % uid("ippan_a1") in options.group(0) and 'value="%d"' % uid("hosa01") not in options.group(0) and 'value="%d"' % uid("admin01") not in options.group(0))
    _, edit_html = page("hosa01", "/admin/user_edit.php?id=%d" % uid("kacho_a"))
    check("管理のアカウントでない人の編集には、ふだんのアカウントの欄が出ない", 'id="personal-account"' not in edit_html)
    link("hosa01", "admin01", "ippan_a1", password="wrong-password")
    check("操作した人のパスワードが違うと、ひも付けない", personal_of("admin01") is None and notice_count("ippan_a1") == 0)
    link("hosa01", "admin01", "hosa01")
    check("管理のアカウントは、ふだんのアカウントにできない", personal_of("admin01") is None)
    status_code, _, _ = link("hosa01", "kacho_a", "ippan_a1")
    check("管理のアカウントでない人には、ひも付けられない（400）", status_code == 400 and one("SELECT personal_user_id FROM users WHERE id = ?", uid("kacho_a")) is None, status_code)
    link("hosa01", "admin01", "ippan_a1")
    check("補佐（開発担当）が、管理者のアカウントをふだんのアカウントにひも付けられる", personal_of("admin01") == uid("ippan_a1"))
    check("ひも付けた人のホームに知らせる（ひも付けの知らせ 1 件）", notice_count("ippan_a1", "link") == 1)
    check("ひも付けを記録に残す", one("SELECT COUNT(*) FROM access_logs WHERE target = ? AND user_id = ?", "user:%d:personal_link" % uid("admin01"), uid("hosa01")) == 1)
    link("admin01", "hosa01", "ippan_a1")
    check("ほかの管理のアカウントにひも付いた人は選べない", personal_of("hosa01") is None)
    link("admin01", "hosa01", "ippan_a2")
    check("管理者が、補佐（開発担当）のアカウントをひも付けられる", personal_of("hosa01") == uid("ippan_a2"))
    _, edit_html = page("admin01", "/admin/user_edit.php?id=%d" % uid("hosa01"))
    link("admin01", "hosa01", "ippan_a2")
    check("今と同じふだんのアカウントは、知らせを増やさない", notice_count("ippan_a2", "link") == 1)
    status_code, _, _ = post("kacho_a", "/admin/user_edit.php?id=%d" % uid("admin01"), {
        "action": "personal_link", "personal_user_id": str(uid("kacho_a")), "reason": "x", "operator_password": users["kacho_a"]["password"]}, get_path="/index.php")
    check("管理者・補佐でない人はひも付けられない（403）", status_code == 403 and personal_of("admin01") == uid("ippan_a1"), status_code)
    _, home_html = page("ippan_a1", "/index.php")
    check("ふだんのアカウントのホームに、ひも付けた人の名前と理由が出る",
          "管理のアカウント（admin01）のふだんのアカウントを、あなたにしました" in home_html and names["hosa01"] in home_html and "本人のふだんのアカウント" in home_html)

    section("G-01", "管理のアカウントにログインがあるたびに、ふだんのアカウントに知らせる")
    before_count = notice_count("ippan_a1", "login")
    client_of("admin01", fresh=True)
    client_of("admin01", fresh=True)
    check("ログインのたびに 1 件ずつ知らせる（まとめない）", notice_count("ippan_a1", "login") == before_count + 2, (before_count, notice_count("ippan_a1", "login")))
    check("知らせに端末を残す", one("SELECT detail FROM admin_account_notices WHERE personal_user_id = ? AND kind = 'login' ORDER BY id DESC LIMIT 1", uid("ippan_a1")) == "Windows の ブラウザー")
    kacho_count = one("SELECT COUNT(*) FROM admin_account_notices")
    client_of("kacho_a", fresh=True)
    check("管理のアカウントでない人のログインでは知らせない", one("SELECT COUNT(*) FROM admin_account_notices") == kacho_count)
    _, home_html = page("ippan_a1", "/index.php")
    check("ふだんのアカウントのホームに、ログインの知らせが出る", "あなたの管理のアカウント（admin01）にログインがありました。端末: Windows の ブラウザー" in home_html)
    _, home_html = page("ippan_a2", "/index.php")
    check("ほかの人のふだんのアカウントには出ない", "（admin01）にログインがありました" not in home_html)

    for _ in range(12):   # 出す数（10 件）を超えたときは、ほかの数だけ出す
        database.execute("INSERT INTO admin_account_notices (admin_user_id, personal_user_id, kind, detail, created_at) VALUES (?, ?, 'login', '検証の端末', datetime('now', 'localtime'))",
                         (uid("admin01"), uid("ippan_a1")))
    _, home_html = page("ippan_a1", "/index.php")
    check("知らせが 10 件を超えたら、10 件だけ出し、ほかの数を出す", home_html.count("心当たりがある（消す）") == 10
          and re.search(r"管理のアカウントの知らせが、ほかに \d+ 件あります", home_html) is not None)

    section("G-16", "知らせを消す（心当たりがある）")
    login_notice_id = one("SELECT MAX(id) FROM admin_account_notices WHERE personal_user_id = ? AND kind = 'login'", uid("ippan_a1"))
    other_notice_id = one("SELECT MAX(id) FROM admin_account_notices WHERE personal_user_id = ?", uid("ippan_a2"))
    status_code, _, _ = post("ippan_a1", "/account_check.php", {"action": "notice_ack", "notice_id": str(other_notice_id)}, get_path="/index.php")
    check("ほかの人の知らせは消せない（404）", status_code == 404 and one("SELECT acknowledged_at FROM admin_account_notices WHERE id = ?", other_notice_id) is None, status_code)
    post("ippan_a1", "/account_check.php", {"action": "notice_ack", "notice_id": str(login_notice_id)}, get_path="/index.php")
    check("心当たりがある知らせは消える", one("SELECT acknowledged_at FROM admin_account_notices WHERE id = ?", login_notice_id) is not None)
    for open_notice_id, in database.execute("SELECT id FROM admin_account_notices WHERE personal_user_id IN (?, ?) AND acknowledged_at IS NULL", (uid("ippan_a1"), uid("ippan_a2"))).fetchall():
        post("ippan_a1" if one("SELECT personal_user_id FROM admin_account_notices WHERE id = ?", open_notice_id) == uid("ippan_a1") else "ippan_a2",
             "/account_check.php", {"action": "notice_ack", "notice_id": str(open_notice_id)}, get_path="/index.php")
    check("ほかの知らせも消せる", notice_count("ippan_a1") == 0 and notice_count("ippan_a2") == 0)

    section("G-14", "点検の依頼（画面から）")
    _, security_html = page("hosa01", "/admin/security.php")
    check("アカウントの凍結の画面に、管理のアカウントごとの点検の状態が出る", 'id="admin-check"' in security_html and "ふだんのアカウント: " + names["ippan_a1"] in security_html)
    post("hosa01", "/admin/security.php", {"action": "admin_check_issue", "user_id": str(uid("admin01"))})
    check_id = one("SELECT id FROM admin_account_checks WHERE admin_user_id = ? AND status = 'pending'", uid("admin01"))
    check("補佐（開発担当）が点検を依頼できる。差出人は依頼した人の名前",
          check_id is not None and one("SELECT requester_name FROM admin_account_checks WHERE id = ?", check_id) == names["hosa01"]
          and one("SELECT requester_id FROM admin_account_checks WHERE id = ?", check_id) == uid("hosa01"))
    post("hosa01", "/admin/security.php", {"action": "admin_check_issue", "user_id": str(uid("admin01"))})
    check("答えを待つ依頼があれば、新しく出さない", one("SELECT COUNT(*) FROM admin_account_checks WHERE admin_user_id = ?", uid("admin01")) == 1)
    status_code, _, _ = post("hosa01", "/admin/security.php", {"action": "admin_check_issue", "user_id": str(uid("kacho_a"))})
    check("管理のアカウントでない人には出せない（404）", status_code == 404, status_code)
    _, home_html = page("ippan_a1", "/index.php")
    check("ふだんのアカウントのホームに、依頼した人の名前で出る",
          "%s さん（システム管理者補佐（開発担当））から、あなたの管理のアカウント（admin01）の点検の依頼が届いています" % names["hosa01"] in home_html
          and "/account_check.php?id=%d" % check_id in home_html)
    for logged_target in ("maintenance:start", "verify_unknown_target:1"):
        database.execute("INSERT INTO access_logs (user_id, action, target, created_at) VALUES (?, 'admin', ?, datetime('now', 'localtime'))", (uid("admin01"), logged_target))
    status_code, check_html = page("ippan_a1", "/account_check.php?id=%d" % check_id)
    check("点検の画面: ユーザー以外の管理の操作は、分野の名前を付けて出す（知らない操作は記録の文字のまま）",
          "メンテナンス（maintenance:start）" in check_html and "verify_unknown_target:1" in check_html)
    login_count = one("SELECT COUNT(*) FROM admin_account_notices WHERE admin_user_id = ? AND kind = 'login'", uid("admin01"))
    check("点検の画面に、期間の中のログインが端末とともに出る（ひも付けてからの %d 回）" % login_count,
          status_code == 200 and login_count >= 2 and "ログイン（%d 回）" % login_count in check_html and "Windows の ブラウザー" in check_html and "ログインの失敗" in check_html, status_code)
    check("点検の画面に、管理の操作が業務の言葉で出る（ふだんのアカウントのひも付け）",
          "%s さん: ふだんのアカウントをひも付け" % names["hosa01"] in check_html)
    status_code, _ = page("ippan_a2", "/account_check.php?id=%d" % check_id)
    check("ほかの人は点検の画面を開けない（404）", status_code == 404, status_code)
    status_code, _, _ = post("ippan_a1", "/account_check.php", {"action": "unknown", "check_id": str(check_id)}, get_path="/index.php")
    check("点検の画面: 知らない操作は断る（400）", status_code == 400, status_code)
    status_code, _, _ = post("ippan_a1", "/account_check.php", {"action": "check_ok", "check_id": "99999999"}, get_path="/index.php")
    check("点検の画面: 無い依頼には答えられない（404）", status_code == 404, status_code)
    original_since_at = one("SELECT since_at FROM admin_account_checks WHERE id = ?", check_id)
    database.execute("UPDATE admin_account_checks SET since_at = datetime('now', 'localtime', '+1 days') WHERE id = ?", (check_id,))
    _, empty_check_html = page("ippan_a1", "/account_check.php?id=%d" % check_id)
    check("点検の画面: 期間の中にログインも管理の操作も無ければ、そう出る",
          "この期間のログインはありません" in empty_check_html and "この期間の管理の操作はありません" in empty_check_html)
    database.execute("UPDATE admin_account_checks SET since_at = ? WHERE id = ?", (original_since_at, check_id))
    database.execute("UPDATE users SET is_admin_deputy_lead = 0 WHERE id = ?", (uid("hosa01"),))
    status_code, _, _ = link("hosa01", "admin01", "ippan_a2")
    check("ふつうの補佐（開発担当でない）は、ひも付けを変えられない（403）", status_code == 403 and personal_of("admin01") == uid("ippan_a1"), status_code)
    status_code, _, _ = link("hosa01", "kacho_a", "ippan_a2")
    check("ふつうの補佐は、管理のアカウントでない人のひも付けの操作もできない（403）", status_code == 403, status_code)
    # 開発担当の復旧の申請があると、ふつうの補佐も承認のために画面に入れる。そこから再初期化を送っても断る
    database.execute("INSERT INTO lead_recovery_requests (user_id, requester_id, requester_name, requester_role, reason, status, created_at)"
                     " VALUES (?, ?, '検証', 'システム管理者', '検証', 'pending', datetime('now', 'localtime'))", (uid("kacho_a"), uid("admin01")))
    check("開発担当の復旧の申請があると、ふつうの補佐も画面に入れる（前提）", page("hosa01", "/admin/security.php")[0] == 200)
    status_code, _, _ = post("hosa01", "/admin/security.php", {"action": "freeze_reinit", "user_id": str(uid("admin01"))})
    check("ふつうの補佐は、画面に入れても、凍結したアカウントを再初期化できない（403）", status_code == 403, status_code)
    status_code, _, _ = post("hosa01", "/admin/security.php", {"action": "admin_check_issue", "user_id": str(uid("admin01"))})
    check("ふつうの補佐は、画面に入れても、点検を依頼できない（403）", status_code == 403, status_code)
    database.execute("DELETE FROM lead_recovery_requests WHERE reason = '検証'")
    database.execute("UPDATE users SET is_admin_deputy_lead = 1 WHERE id = ?", (uid("hosa01"),))
    status_code, _, _ = post("hosa01", "/admin/security.php", {"action": "unknown"})
    check("アカウントの凍結の画面: 知らない操作は断る（400）", status_code == 400, status_code)
    post("ippan_a1", "/account_check.php", {"action": "check_ok", "check_id": str(check_id)}, get_path="/account_check.php?id=%d" % check_id)
    check("「問題ありません」で答え済みになる", one("SELECT status FROM admin_account_checks WHERE id = ?", check_id) == "ok")
    _, home_html = page("ippan_a1", "/index.php")
    check("答えたあとは、ホームに出ない", "点検の依頼が届いています" not in home_html)
    status_code, _ = page("ippan_a1", "/account_check.php?id=%d" % check_id)
    check("答え済みの依頼は開けない（404）", status_code == 404, status_code)

    section("G-14", "点検の依頼（決まった間隔でシステムから）")
    database.execute("UPDATE admin_account_notices SET created_at = datetime('now', 'localtime', '-91 days') WHERE admin_user_id = ? AND kind = 'link'", (uid("hosa01"),))
    database.execute("DELETE FROM app_state WHERE name = 'housekeeping'")
    Client(arguments.base).get("/login.php")
    auto_check_id = one("SELECT id FROM admin_account_checks WHERE admin_user_id = ? AND status = 'pending'", uid("hosa01"))
    check("ひも付けから 90 日を超えると、システムが点検を依頼する（差出人はシステム）",
          auto_check_id is not None and one("SELECT requester_id FROM admin_account_checks WHERE id = ?", auto_check_id) is None
          and one("SELECT requester_name FROM admin_account_checks WHERE id = ?", auto_check_id) == "システム")
    check("前の点検から 90 日たっていない管理のアカウントには出さない", one("SELECT COUNT(*) FROM admin_account_checks WHERE admin_user_id = ?", uid("admin01")) == 1)
    _, home_html = page("ippan_a2", "/index.php")
    check("システムからの依頼は「システムから」と出る", "システムから、あなたの管理のアカウント（hosa01）の点検の依頼が届いています" in home_html)

    section("G-03", "答えのない点検の依頼を、ほかの人に知らせる")
    database.execute("UPDATE admin_account_checks SET created_at = datetime('now', 'localtime', '-15 days') WHERE id = ?", (auto_check_id,))
    overdue_text = "管理のアカウント（hosa01）の点検の答えがありません"
    check("14 日を超えると、ほかの人のふだんのアカウントのホームに出る", overdue_text in page("ippan_a1", "/index.php")[1])
    check("管理者のホームにも出る", overdue_text in page("admin01", "/index.php")[1])
    check("本人のふだんのアカウントには、ほかの人向けの知らせは出ない", overdue_text not in page("ippan_a2", "/index.php")[1])

    section("G-16", "心当たりがない（点検の依頼から）: 管理のアカウントを凍結する")
    client_of("hosa01", fresh=True)
    post("ippan_a2", "/account_check.php", {"action": "check_report", "check_id": str(auto_check_id)}, get_path="/account_check.php?id=%d" % auto_check_id)
    check("依頼は「心当たりがない」で答え済みになる", one("SELECT status FROM admin_account_checks WHERE id = ?", auto_check_id) == "reported")
    check("管理のアカウントを凍結する（ほかに管理者がいるので、ログインを止める）", one("SELECT frozen_at FROM users WHERE id = ?", uid("hosa01")) is not None)
    check("凍結のもとの知らせを、管理のアカウントに残す（知らせた人は、ふだんのアカウントの人）",
          one("SELECT actor_name FROM security_notices WHERE user_id = ? AND kind = 'admin_report'", uid("hosa01")) == names["ippan_a2"])
    status_code, location, _ = client_of("hosa01").get("/index.php")
    check("凍結した管理のアカウントの、今のログインは切れる", status_code in (302, 303) and "/login.php" in (location or ""), (status_code, location))
    check("ほかの人のふだんのアカウントのホームに、凍結を知らせる", "管理のアカウント（hosa01）が凍結しています" in page("ippan_a1", "/index.php")[1])
    _, security_html = page("admin01", "/admin/security.php")
    check("アカウントの凍結の画面に、ふだんのアカウントからの知らせとして出る", "ふだんのアカウントからの知らせ" in security_html and "知らせた人" in security_html)
    check("凍結した管理のアカウントには、点検を依頼できない", one("SELECT COUNT(*) FROM admin_account_checks WHERE admin_user_id = ? AND status = 'pending'", uid("hosa01")) == 0
          and post("admin01", "/admin/security.php", {"action": "admin_check_issue", "user_id": str(uid("hosa01"))})[0] == 400)

    section("G-16", "心当たりがない（ログインの知らせから）: 最後の管理者はログインを止めずに切る")
    client_of("admin01", fresh=True)
    admin_login_notice_id = one("SELECT MAX(id) FROM admin_account_notices WHERE personal_user_id = ? AND kind = 'login'", uid("ippan_a1"))
    post("ippan_a1", "/account_check.php", {"action": "notice_report", "notice_id": str(admin_login_notice_id)}, get_path="/index.php")
    check("知らせは「心当たりがない」で答え済みになる", one("SELECT reported_at FROM admin_account_notices WHERE id = ?", admin_login_notice_id) is not None)
    check("ほかに凍結していない管理者がいないので、ログインは止めない（凍結の記録は残す）",
          one("SELECT frozen_at FROM users WHERE id = ?", uid("admin01")) is None and one("SELECT COUNT(*) FROM account_freezes WHERE user_id = ?", uid("admin01")) == 1)
    status_code, location, _ = clients["admin01"].get("/index.php")
    check("今のログインは切る", status_code in (302, 303) and "/login.php" in (location or ""), (status_code, location))

    section("G-14", "ひも付けを外す")
    database.execute("UPDATE users SET frozen_at = NULL WHERE id = ?", (uid("hosa01"),))
    client_of("hosa01", fresh=True)
    post("hosa01", "/admin/security.php", {"action": "admin_check_issue", "user_id": str(uid("admin01"))})
    link("hosa01", "admin01", None, reason="異動")
    check("外すと、ふだんのアカウントが空になる", personal_of("admin01") is None)
    check("前のふだんのアカウントに知らせる", notice_count("ippan_a1", "unlink") == 1)
    check("前のふだんのアカウントのホームに「あなたを外しました」と出る", "管理のアカウント（admin01）のふだんのアカウントから、あなたを外しました" in page("ippan_a1", "/index.php")[1])
    check("凍結が解けた管理のアカウントのホームに、ふだんのアカウントからの知らせで凍結したことが出る",
          "ふだんのアカウント（%s さん）から「心当たりがない」と知らせがあり、このアカウントを凍結しました" % names["ippan_a2"] in page("hosa01", "/index.php")[1])
    check("答えを待つ点検の依頼は取り消す", one("SELECT COUNT(*) FROM admin_account_checks WHERE admin_user_id = ? AND status = 'pending'", uid("admin01")) == 0)
    before_count = one("SELECT COUNT(*) FROM admin_account_notices WHERE kind = 'login'")
    client_of("admin01", fresh=True)
    check("外したあとは、ログインを知らせない", one("SELECT COUNT(*) FROM admin_account_notices WHERE kind = 'login'") == before_count)
    return summary()


if __name__ == "__main__":
    sys.exit(main())

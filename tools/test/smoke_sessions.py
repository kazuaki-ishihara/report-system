#!/usr/bin/env python3
"""アクセス中の利用者（G-28 §11・K-093。ローカル検証環境専用。dev_seed.php の直後に実行する）。

- ログインした人が画面を開くと、アクセス中の記録が残る（ログインし終えた人だけ）。ログアウトで消える
- 一覧は、システム管理者と補佐の全員が見る（ほかの人は 403）。最後の操作から 15 分以内の人だけを出す
- 強制ログアウト: 理由・パスワード・2 段階認証のコード。自分は不可。ふつうの補佐はシステム管理者・補佐を切れない
  切ると、その人のログインはすべて切れ、本人のホームに知らせが出る。記録に残す
- IP アドレスは残さない

    php tools/test/dev_seed.php --yes
    python3 tools/test/smoke_sessions.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
"""
import argparse
import json
import os
import re
import sqlite3
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from lib_http import check, csrf, login, section, summary, totp, without_phrase_markup  # noqa: E402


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
        status_code, _location, page_html = client_of(login_id).get(path)
        return status_code, without_phrase_markup(page_html)

    def force_logout(actor_login_id, target_login_id, reason_text="確かめのため", password=None):
        _status, _location, page_html = client_of(actor_login_id).get("/admin/sessions.php")
        database.execute("UPDATE users SET totp_last_step = NULL WHERE id = ?", (users[actor_login_id]["id"],))
        status_code, location, response_html = client_of(actor_login_id).post("/admin/sessions.php", {
            "csrf_token": csrf(page_html), "request_key": os.urandom(16).hex(), "action": "force_logout", "user_id": str(users[target_login_id]["id"]),
            "reason": reason_text, "operator_password": users[actor_login_id]["password"] if password is None else password,
            "operator_code": totp(users[actor_login_id]["totp"])})
        if location:
            status_code, _location, response_html = client_of(actor_login_id).get(location)
        return status_code, without_phrase_markup(response_html)

    section("G-28", "アクセス中の記録と一覧（K-093）")
    for login_id in ("admin01", "kacho_a", "hosa01", "ippan_a1"):
        page(login_id, "/index.php")
    check("画面を開くと、アクセス中の記録が残る（4 人）", one("SELECT COUNT(DISTINCT user_id) FROM active_sessions") == 4, one("SELECT COUNT(*) FROM active_sessions"))
    column_names = [row[1] for row in database.execute("PRAGMA table_info(active_sessions)")]
    check("IP アドレス・セッションの ID は残さない（鍵はハッシュ）", not any("ip" in name for name in column_names)
          and all(len(row[0]) == 64 for row in database.execute("SELECT session_key FROM active_sessions")), column_names)
    status_code, list_html = page("admin01", "/admin/sessions.php")
    check("システム管理者は一覧を開け、名前・課・最後の操作・ログイン・端末が出る", status_code == 200 and "A課長" in list_html and "A課" in list_html
          and "最後の操作" in list_html and "ログイン" in list_html, status_code)
    check("メニューに「アクセス中の利用者」", "/admin/sessions.php" in page("admin01", "/index.php")[1])
    status_code, list_html = page("hosa01", "/admin/sessions.php")
    check("補佐（ふつうの補佐）も一覧を開ける", status_code == 200 and "A課長" in list_html, status_code)
    for login_id in ("kacho_a", "ippan_a1"):
        check("システム管理者・補佐でない人は開けない（403）: " + login_id, page(login_id, "/admin/sessions.php")[0] == 403)
    database.execute("UPDATE active_sessions SET last_seen_at = datetime('now', 'localtime', '-20 minutes') WHERE user_id = ?", (users["ippan_a1"]["id"],))
    check("最後の操作から 15 分を過ぎた人は出ない", "A一般1" not in page("admin01", "/admin/sessions.php")[1])

    section("G-21", "メンテナンス中にすると追い出される人の数（K-094）")
    # ログインが切れていない（最後の操作から 30 分以内の）、システム管理者・補佐でない人: kacho_a と ippan_a1（20 分前）の 2 人
    top_html = page("admin01", "/admin/index.php")[1]
    check("管理のトップのメンテナンスの欄に、追い出される人の数（管理者・補佐を除く。30 分以内）", "今ログインしている人: 2 人" in top_html and "/admin/sessions.php" in top_html,
          re.findall(r"今ログインしている人: \d+ 人", top_html))
    check("メンテナンス中にする確認の表示にも、同じ数", "今ログインしている 2 人（システム管理者・補佐を除く）がログアウトされます。" in top_html)
    database.execute("UPDATE active_sessions SET last_seen_at = datetime('now', 'localtime', '-40 minutes') WHERE user_id = ?", (users["ippan_a1"]["id"],))
    check("ログインが切れた人（最後の操作から 30 分を過ぎた人）は数えない", "今ログインしている人: 1 人" in page("admin01", "/admin/index.php")[1])
    database.execute("UPDATE active_sessions SET last_seen_at = datetime('now', 'localtime', '-40 minutes') WHERE user_id = ?", (users["kacho_a"]["id"],))
    top_html = page("admin01", "/admin/index.php")[1]
    check("0 人のときは、確認の表示は、保存などの操作ができなくなることを知らせる", "今ログインしている人: 0 人" in top_html and "管理者・補佐以外の人は、終わるまで保存などの操作ができません。それでも" in top_html)
    database.execute("UPDATE active_sessions SET last_seen_at = datetime('now', 'localtime') WHERE user_id = ?", (users["kacho_a"]["id"],))

    section("G-28", "強制ログアウト（K-093）")
    status_code, _ = force_logout("hosa01", "admin01")
    check("ふつうの補佐は、システム管理者を切れない（403）", status_code == 403, status_code)
    status_code, _ = force_logout("admin01", "admin01")
    check("自分は切れない（403）", status_code == 403, status_code)
    session_version_before = one("SELECT session_version FROM users WHERE id = ?", users["kacho_a"]["id"])
    status_code, list_html = force_logout("admin01", "kacho_a", password="wrong-password")
    check("パスワードが違うと切らない", "パスワードが違います" in list_html and one("SELECT session_version FROM users WHERE id = ?", users["kacho_a"]["id"]) == session_version_before)
    status_code, list_html = force_logout("admin01", "kacho_a", reason_text="")
    check("理由が無いと切らない", "理由" in list_html and one("SELECT session_version FROM users WHERE id = ?", users["kacho_a"]["id"]) == session_version_before)
    status_code, list_html = force_logout("admin01", "kacho_a", reason_text="端末をなくしたと連絡があったため")
    check("強制ログアウトすると、ログインの版が上がり、アクセス中の記録が消え、記録に残す", "ログインを切りました" in list_html
          and one("SELECT session_version FROM users WHERE id = ?", users["kacho_a"]["id"]) == session_version_before + 1
          and one("SELECT COUNT(*) FROM active_sessions WHERE user_id = ?", users["kacho_a"]["id"]) == 0
          and one("SELECT COUNT(*) FROM forced_logouts WHERE user_id = ?", users["kacho_a"]["id"]) == 1
          and one("SELECT COUNT(*) FROM access_logs WHERE target = ?", "session:force_logout:%d" % users["kacho_a"]["id"]) == 1)
    status_code, location, _ = client_of("kacho_a").get("/index.php")
    check("切られた人は、次の操作でログインの画面に戻る", status_code in (302, 303) and "login.php" in (location or ""), (status_code, location))
    clients.pop("kacho_a", None)
    home_html = page("kacho_a", "/index.php")[1]
    check("ログインし直すと、本人のホームに強制ログアウトの知らせ（だれが・理由）", "あなたのログインを切りました" in home_html and "端末をなくしたと連絡があったため" in home_html
          and "システム管理者" in home_html)
    check("ほかの人のホームには出ない", "あなたのログインを切りました" not in page("ippan_a2", "/index.php")[1])
    status_code, _ = force_logout("hosa01", "kacho_a", reason_text="補佐からの確かめ")
    check("ふつうの補佐は、一般の利用者を切れる", status_code == 200 and one("SELECT COUNT(*) FROM forced_logouts WHERE user_id = ?", users["kacho_a"]["id"]) == 2, status_code)
    _status, _location, admin_list_html = client_of("admin01").get("/admin/sessions.php")
    status_code, _location, _html = client_of("admin01").post("/admin/sessions.php", {"csrf_token": csrf(admin_list_html), "request_key": os.urandom(16).hex(),
                                                                                       "action": "unknown"})
    check("知らない操作は断る（400）", status_code == 400, status_code)

    section("G-28", "強制ログアウトの 1 分の猶予（K-095）")
    clients.pop("kacho_a", None)   # 上の補佐の強制ログアウトで切れている。ログインし直す
    page("kacho_a", "/index.php")
    client_of("admin01").headers["X-Verify-Grace"] = "60"
    session_version_before = one("SELECT session_version FROM users WHERE id = ?", users["kacho_a"]["id"])
    status_code, list_html = force_logout("admin01", "kacho_a", reason_text="猶予の確かめ")
    del client_of("admin01").headers["X-Verify-Grace"]
    check("猶予があると、押したときには切らず、1 分後に切ると知らせる", "1 分後に切ります" in list_html and "にログインを切ります" in list_html
          and one("SELECT session_version FROM users WHERE id = ?", users["kacho_a"]["id"]) == session_version_before, re.findall(r'flash[^>]*>[^<]{0,120}', list_html)[:3])
    status_code, _location, check_text = client_of("kacho_a").get("/session_check.php?peek=1")
    check_info = json.loads(check_text) if status_code == 200 else {}
    check("猶予の間、本人の様子見に残りの秒数が返る（報告の画面はこれを見て下書きに保存する）", isinstance(check_info.get("logout_in"), int) and 0 < check_info["logout_in"] <= 60, check_text[:200])
    check("猶予の間は、本人はまだ操作できる", page("kacho_a", "/index.php")[0] == 200)
    check("猶予の間は、本人のホームに強制ログアウトの知らせはまだ出ない（切った後に出す）", "猶予の確かめ" not in page("kacho_a", "/index.php")[1])
    database.execute("UPDATE forced_logouts SET logout_at = datetime('now', 'localtime', '-1 seconds') WHERE user_id = ? AND applied_at IS NULL", (users["kacho_a"]["id"],))
    status_code, location, _ = client_of("kacho_a").get("/index.php")
    check("切る時刻が来ると、次の操作でログインが切れる（ログインの版が上がる）", status_code in (302, 303) and "login.php" in (location or "")
          and one("SELECT session_version FROM users WHERE id = ?", users["kacho_a"]["id"]) == session_version_before + 1, (status_code, location))
    clients.pop("kacho_a", None)
    check("切った後は、本人のホームに知らせが出る", "猶予の確かめ" in page("kacho_a", "/index.php")[1])
    database.execute("UPDATE active_sessions SET last_seen_at = '2000-01-01 00:00:00' WHERE user_id = ?", (users["kacho_a"]["id"],))
    client_of("kacho_a").get("/session_check.php?peek=1")
    check("様子見は操作とみなさない（最後の操作を書かない）", one("SELECT MAX(last_seen_at) FROM active_sessions WHERE user_id = ?", users["kacho_a"]["id"]) == "2000-01-01 00:00:00")
    page("kacho_a", "/index.php")

    section("G-21", "メンテナンス中にするまでの 2 分の猶予（K-095）")
    def start_maintenance(grace_text):
        _status, _location, top_html = client_of("admin01").get("/admin/index.php")
        client_of("admin01").headers["X-Verify-Grace"] = grace_text
        result = client_of("admin01").post("/admin/index.php", {"csrf_token": csrf(top_html), "request_key": os.urandom(16).hex(), "action": "maintenance_start",
                                                                "until": time.strftime("%Y-%m-%dT%H:%M", time.localtime(time.time() + 3600)), "message": ""})
        del client_of("admin01").headers["X-Verify-Grace"]
        return result
    status_code, location, _ = start_maintenance("120")
    top_html = page("admin01", "/admin/index.php")[1]
    check("猶予があると、すぐにはメンテナンス中にせず、予告中と出す（取りやめのボタン）", "メンテナンスの予告中" in top_html and "メンテナンスを取りやめる" in top_html
          and "にメンテナンス中になります" in top_html, (status_code, location))
    status_code, home_html = page("ippan_b1", "/index.php")
    check("予告の間、ほかの人の画面に予告が出て、まだ操作できる", status_code == 200 and "からメンテナンスのため、保存などの操作ができなくなります" in home_html
          and "自動で下書きに保存します" in home_html, status_code)
    status_code, _location, check_text = client_of("ippan_b1").get("/session_check.php?peek=1")
    check_info = json.loads(check_text) if status_code == 200 else {}
    check("予告の間、様子見に残りの秒数が返る", isinstance(check_info.get("maintenance_in"), int) and 0 < check_info["maintenance_in"] <= 120, check_text[:200])
    _status, _location, admin_check_text = client_of("admin01").get("/session_check.php?peek=1")
    check("管理者・補佐には残りの秒数を返さない（追い出されないため）", json.loads(admin_check_text).get("maintenance_in") is None)
    state_text = one("SELECT value FROM app_state WHERE name = 'maintenance'")
    state = json.loads(state_text)
    state["starts_at"] = time.strftime("%Y-%m-%d %H:%M:%S", time.localtime(time.time() - 1))
    database.execute("UPDATE app_state SET value = ? WHERE name = 'maintenance'", (json.dumps(state, ensure_ascii=False),))
    status_code, location, _ = client_of("ippan_b1").get("/index.php")
    check("始まる時刻が来ると、メンテナンス中になり、ほかの人はログアウトされる", status_code in (302, 303) and "login.php" in (location or ""), (status_code, location))
    clients.pop("ippan_b1", None)
    top_html = page("admin01", "/admin/index.php")[1]
    check("管理のトップは「メンテナンス中」", "メンテナンスを終える" in top_html and "メンテナンスの予告中" not in top_html)
    _status, _location, top_html = client_of("admin01").get("/admin/index.php")
    client_of("admin01").post("/admin/index.php", {"csrf_token": csrf(top_html), "request_key": os.urandom(16).hex(), "action": "maintenance_end"})
    start_maintenance("120")
    _status, _location, top_html = client_of("admin01").get("/admin/index.php")
    client_of("admin01").post("/admin/index.php", {"csrf_token": csrf(top_html), "request_key": os.urandom(16).hex(), "action": "maintenance_end"})
    check("予告の間に取りやめると、メンテナンスにならない", one("SELECT COUNT(*) FROM app_state WHERE name = 'maintenance'") == 0 and page("ippan_b1", "/index.php")[0] == 200)

    section("G-28", "ログアウトで記録が消える（K-093）")
    page("ippan_a2", "/index.php")
    check("前提: ippan_a2 のアクセス中の記録がある", one("SELECT COUNT(*) FROM active_sessions WHERE user_id = ?", users["ippan_a2"]["id"]) >= 1)
    _status, _location, home_html = client_of("ippan_a2").get("/index.php")
    client_of("ippan_a2").post("/logout.php", {"csrf_token": csrf(home_html)})
    check("ログアウトすると、そのログインの記録が消える", one("SELECT COUNT(*) FROM active_sessions WHERE user_id = ?", users["ippan_a2"]["id"]) == 0)
    return summary()


if __name__ == "__main__":
    sys.exit(main())

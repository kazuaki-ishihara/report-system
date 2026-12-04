#!/usr/bin/env python3
"""役職の順位で報告を見る範囲の確認（K-085。ローカル検証環境専用。dev_seed.php の直後に実行する）。

- 確認者・課長は、自分より下の役職の人の報告だけを見る（横並び・上長の報告は見ない）
- 提出状況では、見られない人の行を出さず、催促しない（件数には入れる）。チェックの人数も見られる人だけ
- 兼務の課でも同じ（その課の自分より下の人は見る）。部長は課長の報告を見る

    php tools/test/dev_seed.php --yes
    python3 tools/test/smoke_rank_view.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
"""
import argparse
import datetime
import json
import os
import re
import sqlite3
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from lib_http import check, csrf, login, section, summary  # noqa: E402

NAME_BY_LOGIN = {"kacho_a": "A課長", "dairi_a": "A代理", "leader_a": "Aリーダー", "ippan_a1": "A一般1"}


def main():
    argument_parser = argparse.ArgumentParser()
    argument_parser.add_argument("--base", default="http://127.0.0.1:8000")
    argument_parser.add_argument("--db", required=True)
    arguments = argument_parser.parse_args()
    test_dir = os.path.dirname(os.path.abspath(__file__))
    seed = json.load(open(os.path.join(test_dir, "output_dev_users.json"), encoding="utf-8"))
    users = seed["users"]
    department_id = seed["dept_a"]
    database = sqlite3.connect(arguments.db, timeout=10, isolation_level=None)
    today = datetime.date.today()
    period = (today.replace(day=1) - datetime.timedelta(days=1)).strftime("%Y-%m")
    clients = {}

    def client_of(login_id):
        if login_id not in clients:
            clients[login_id] = login(arguments.base, login_id, users[login_id])
        return clients[login_id]

    def uid(login_id):
        return users[login_id]["id"]

    project_id = database.execute("SELECT id FROM projects ORDER BY id LIMIT 1").fetchone()[0]
    report_id_by_login = {}
    for owner_login in NAME_BY_LOGIN:
        report_id = database.execute(
            "INSERT INTO report_records (user_id, department_id, period, status, revision, unchanged, submitted_at, created_at, updated_at)"
            " VALUES (?, ?, ?, 'submitted', 0, 1, datetime('now'), datetime('now'), datetime('now'))", (uid(owner_login), department_id, period)).lastrowid
        database.execute("INSERT INTO report_projects (report_id, project_id, sort_order) VALUES (?, ?, 1)", (report_id, project_id))
        report_id_by_login[owner_login] = report_id

    status_path = "/status/index.php?period=%s&dept=%d" % (period, department_id)

    def listed_names(login_id):
        """提出状況の人ごとの行に出る名前"""
        _, _, page_html = client_of(login_id).get(status_path)
        rows = re.findall(r"<li>(.*?)</li>", page_html, re.S)
        return {owner_login for owner_login, name in NAME_BY_LOGIN.items() if any(name in row for row in rows)}

    def expect(title, viewer_login, visible_owner_logins):
        section("G-05", "役職の順位で見る範囲: " + title)
        for owner_login, report_id in report_id_by_login.items():
            if owner_login == viewer_login:
                continue
            visible = owner_login in visible_owner_logins
            code = client_of(viewer_login).get("/reports/view.php?id=%d" % report_id)[0]
            check("%s: %s は %s の報告を%s" % (title, viewer_login, owner_login, "見られる" if visible else "見られない（404）"),
                  code == 200 if visible else code == 404, code)
        section("G-08", "役職の順位で見る範囲（提出状況）: " + title)
        names = listed_names(viewer_login) - {viewer_login}
        check("%s: %s の提出状況の行は見られる人だけ" % (title, viewer_login), names == set(visible_owner_logins), sorted(names))

    # dev_seed: A 課の課長 kacho_a（課長）、確認者 dairi_a（課長代理）・leader_a（主任）、一般 ippan_a1
    expect("主任", "leader_a", {"ippan_a1"})
    expect("課長代理", "dairi_a", {"ippan_a1", "leader_a"})
    expect("課長", "kacho_a", {"ippan_a1", "leader_a", "dairi_a"})
    expect("ほかの課の課長", "kacho_b", set())

    section("G-08", "役職の順位で見る範囲（チェックの人数・管理者の提出状況）")
    _, _, admin_html = client_of("admin01").get(status_path)
    admin_rows = re.findall(r"<li>(.*?)</li>", admin_html, re.S)
    check("管理者の提出状況には全員の行が出る", all(any(name in row for row in admin_rows) for name in NAME_BY_LOGIN.values()))

    def check_count_of(owner_login):
        row = next((row for row in admin_rows if NAME_BY_LOGIN[owner_login] in row), "")
        match = re.search(r"(\d+)\s*/\s*(\d+)", re.sub(r"<[^>]+>", " ", row))
        return int(match.group(2)) if match else None

    # チェックを求める人は、見られる人のうち「チェックする」の人（課長代理は既定でする、主任はしない。K-039）
    database.execute("UPDATE department_reviewers SET does_check = 1 WHERE department_id = ?", (department_id,))
    _, _, admin_html = client_of("admin01").get(status_path)
    admin_rows = re.findall(r"<li>(.*?)</li>", admin_html, re.S)
    for owner_login, expected_count in (("ippan_a1", 3), ("leader_a", 2), ("dairi_a", 1), ("kacho_a", 0)):
        check("%s の報告のチェックの人数は %d" % (owner_login, expected_count), check_count_of(owner_login) == expected_count, check_count_of(owner_login))

    section("G-08", "役職の順位で見る範囲（催促）")
    _, _, leader_html = client_of("leader_a").get(status_path)
    database.execute("DELETE FROM report_records WHERE id IN (?, ?)", (report_id_by_login["kacho_a"], report_id_by_login["dairi_a"]))
    database.execute("DELETE FROM report_projects WHERE report_id IN (?, ?)", (report_id_by_login["kacho_a"], report_id_by_login["dairi_a"]))
    _, _, leader_html = client_of("leader_a").get(status_path + "&filter=not_submitted")
    client_of("leader_a").post(status_path, {"csrf_token": csrf(leader_html), "request_key": os.urandom(16).hex(), "action": "remind"})
    reminded = {row[0] for row in database.execute("SELECT user_id FROM report_reminders WHERE sent_by = ? AND period = ?", (uid("leader_a"), period))}
    check("主任は、提出していない課長・課長代理に催促しない", not reminded & {uid("kacho_a"), uid("dairi_a")}, sorted(reminded))
    for owner_login in ("kacho_a", "dairi_a"):
        report_id = database.execute(
            "INSERT INTO report_records (user_id, department_id, period, status, revision, unchanged, submitted_at, created_at, updated_at)"
            " VALUES (?, ?, ?, 'submitted', 0, 1, datetime('now'), datetime('now'), datetime('now'))", (uid(owner_login), department_id, period)).lastrowid
        database.execute("INSERT INTO report_projects (report_id, project_id, sort_order) VALUES (?, ?, 1)", (report_id, project_id))
        report_id_by_login[owner_login] = report_id

    # 兼務: B 課の課長 kacho_b を A 課の課長にも（課長は課に 1 人なので、A 課の課長の席を kacho_b に移す。kacho_a は役職が課長のまま A 課にいる）
    # 兼務の課でも、自分より下の人だけ
    database.execute("UPDATE department_reviewers SET user_id = ? WHERE department_id = ? AND is_final = 1", (uid("kacho_b"), department_id))
    clients.pop("kacho_b", None)
    expect("兼務の課長", "kacho_b", {"ippan_a1", "leader_a", "dairi_a"})
    # 部長は課長の報告を見る
    database.execute("UPDATE users SET role_title = '部長' WHERE id = ?", (uid("kacho_b"),))
    clients.pop("kacho_b", None)
    expect("部長（兼務の課長）", "kacho_b", {"ippan_a1", "leader_a", "dairi_a", "kacho_a"})
    database.execute("UPDATE users SET role_title = '課長' WHERE id = ?", (uid("kacho_b"),))
    database.execute("UPDATE department_reviewers SET user_id = ? WHERE department_id = ? AND is_final = 1", (uid("kacho_a"), department_id))

    # 役職が役割に合わない人（K-069）: 役職が一般の課長・確認者でも、役割の分で判定する（見る側も、見られる側も）
    database.execute("UPDATE users SET role_title = '一般' WHERE id IN (?, ?)", (uid("kacho_a"), uid("leader_a")))
    clients.pop("kacho_a", None)
    clients.pop("leader_a", None)
    expect("役職が一般の課長", "kacho_a", {"ippan_a1", "leader_a", "dairi_a"})
    expect("役職が一般の確認者", "leader_a", {"ippan_a1"})
    expect("課長代理から、役職が一般の課長・確認者", "dairi_a", {"ippan_a1", "leader_a"})
    database.execute("UPDATE users SET role_title = '課長' WHERE id = ?", (uid("kacho_a"),))
    database.execute("UPDATE users SET role_title = '主任' WHERE id = ?", (uid("leader_a"),))
    for login_id in ("kacho_a", "leader_a"):
        clients.pop(login_id, None)

    # ---- 課の管理の仕方とライン（K-090） ----
    seed_team_id = database.execute("SELECT team_id FROM department_reviewers WHERE department_id = ? AND user_id = ?", (department_id, uid("leader_a"))).fetchone()[0]
    check("前提: テストデータで、主任 leader_a は A 課のラインの担当", seed_team_id is not None)
    # ippan_a2 を 2 人目の課長代理（確認者）にして、課長代理どうし・ライン・主任を確かめる
    NAME_BY_LOGIN["ippan_a2"] = "A一般2"
    database.execute("UPDATE users SET role_title = '課長代理' WHERE id = ?", (uid("ippan_a2"),))
    database.execute("INSERT INTO department_reviewers (department_id, user_id, is_final, sort_order, team_id, does_check) VALUES (?, ?, 0, 9, NULL, 1)",
                     (department_id, uid("ippan_a2")))
    report_id = database.execute(
        "INSERT INTO report_records (user_id, department_id, period, status, revision, unchanged, submitted_at, created_at, updated_at)"
        " VALUES (?, ?, ?, 'submitted', 0, 1, datetime('now'), datetime('now'), datetime('now'))", (uid("ippan_a2"), department_id, period)).lastrowid
    database.execute("INSERT INTO report_projects (report_id, project_id, sort_order) VALUES (?, ?, 1)", (report_id, project_id))
    report_id_by_login["ippan_a2"] = report_id
    database.execute("UPDATE departments SET review_scope = 'department' WHERE id = ?", (department_id,))
    # 課全体の課: 課長代理どうしは、お互いの報告を見てチェックし合う（上の課長の報告は見ない）
    expect("課全体の課の課長代理（課長代理どうし）", "dairi_a", {"ippan_a1", "leader_a", "ippan_a2"})
    expect("課全体の課の 2 人目の課長代理", "ippan_a2", {"ippan_a1", "leader_a", "dairi_a"})
    expect("課全体の課の主任（テストデータの A ラインの担当。一般職も A ライン）", "leader_a", {"ippan_a1"})
    database.execute("UPDATE department_reviewers SET does_check = 1 WHERE department_id = ?", (department_id,))
    _, _, admin_html = client_of("admin01").get(status_path)
    admin_rows = re.findall(r"<li>(.*?)</li>", admin_html, re.S)
    section("G-08", "課全体の課の課長代理どうしのチェックの人数（K-090）")
    check("課長代理の報告のチェックの人数に、もう 1 人の課長代理が入る（課長と課長代理で 2）", check_count_of("dairi_a") == 2, check_count_of("dairi_a"))

    # ラインごとの課: 課長代理は担当のラインの人だけ。課長代理どうしでも、別のラインなら見ない（今までどおり）
    now_text = datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    team_one = database.execute("INSERT INTO department_teams (department_id, name, sort_order, is_active, created_at, updated_at) VALUES (?, '確かめ 1', 1, 1, ?, ?)",
                                (department_id, now_text, now_text)).lastrowid
    team_two = database.execute("INSERT INTO department_teams (department_id, name, sort_order, is_active, created_at, updated_at) VALUES (?, '確かめ 2', 2, 1, ?, ?)",
                                (department_id, now_text, now_text)).lastrowid
    database.execute("UPDATE department_reviewers SET team_id = ? WHERE department_id = ? AND user_id = ?", (team_one, department_id, uid("dairi_a")))
    database.execute("UPDATE department_reviewers SET team_id = ? WHERE department_id = ? AND user_id = ?", (team_two, department_id, uid("ippan_a2")))
    database.execute("UPDATE users SET team_id = ? WHERE id = ?", (team_one, uid("ippan_a1")))
    database.execute("UPDATE users SET team_id = ? WHERE id = ?", (team_two, uid("leader_a")))
    database.execute("UPDATE departments SET review_scope = 'team' WHERE id = ?", (department_id,))
    for login_id in ("dairi_a", "ippan_a2", "leader_a"):
        clients.pop(login_id, None)
    expect("ラインごとの課の課長代理（ライン 1）", "dairi_a", {"ippan_a1"})
    expect("ラインごとの課の課長代理（ライン 2）", "ippan_a2", {"leader_a"})
    expect("ラインごとの課の課長", "kacho_a", {"ippan_a1", "leader_a", "dairi_a", "ippan_a2"})
    # ラインごとの課で、担当のラインが決まっていない課長代理は、ラインに入っていない人だけ（隣のラインは見ない）
    database.execute("UPDATE department_reviewers SET team_id = NULL WHERE department_id = ? AND user_id = ?", (department_id, uid("ippan_a2")))
    clients.pop("ippan_a2", None)
    expect("ラインごとの課の、担当のラインが無い課長代理（ライン 1・2 の人も、同じ課長代理も見ない）", "ippan_a2", set())
    database.execute("UPDATE department_reviewers SET team_id = ? WHERE department_id = ? AND user_id = ?", (team_two, department_id, uid("ippan_a2")))
    clients.pop("ippan_a2", None)

    # 課全体の課の主任: ラインで絞らない。隣のラインの一般職も見る（K-098）
    database.execute("UPDATE departments SET review_scope = 'department' WHERE id = ?", (department_id,))
    database.execute("UPDATE department_reviewers SET team_id = ? WHERE department_id = ? AND user_id = ?", (team_two, department_id, uid("leader_a")))
    database.execute("UPDATE users SET team_id = NULL WHERE id = ?", (uid("leader_a"),))
    for login_id in ("dairi_a", "ippan_a2", "leader_a"):
        clients.pop(login_id, None)
    expect("課全体の課の主任（ライン 2 の担当。一般職はライン 1）: 隣のラインの一般職も見る（K-098）", "leader_a", {"ippan_a1"})
    database.execute("UPDATE users SET team_id = ? WHERE id = ?", (team_two, uid("ippan_a1")))
    clients.pop("leader_a", None)
    expect("課全体の課の主任（ライン 2 の担当。一般職もライン 2）", "leader_a", {"ippan_a1"})
    expect("課全体の課の課長代理は、担当のラインがあっても課の全員", "dairi_a", {"ippan_a1", "leader_a", "ippan_a2"})

    # 課全体の課で担当のラインが無い主任も、課の一般職を見る（K-098）
    database.execute("UPDATE department_reviewers SET team_id = NULL WHERE department_id = ? AND user_id = ?", (department_id, uid("leader_a")))
    clients.pop("leader_a", None)
    expect("課全体の課の、担当のラインが無い主任（課の一般職を見る。K-098）", "leader_a", {"ippan_a1"})

    # 課全体の課で、主任が 2 つのラインに 1 人ずつ: 隣のラインの一般職は見て、隣のラインの主任は見ない（K-098）
    database.execute("UPDATE users SET role_title = '主任', team_id = ? WHERE id = ?", (team_one, uid("ippan_a2")))
    database.execute("UPDATE department_reviewers SET team_id = ? WHERE department_id = ? AND user_id = ?", (team_one, department_id, uid("ippan_a2")))
    database.execute("UPDATE department_reviewers SET team_id = ? WHERE department_id = ? AND user_id = ?", (team_two, department_id, uid("leader_a")))
    database.execute("UPDATE users SET team_id = ? WHERE id = ?", (team_two, uid("leader_a")))
    database.execute("UPDATE users SET team_id = ? WHERE id = ?", (team_one, uid("ippan_a1")))
    for login_id in ("leader_a", "ippan_a2", "dairi_a"):
        clients.pop(login_id, None)
    expect("課全体の課の主任（ライン 2）: 隣のライン 1 の一般職は見て、ライン 1 の主任は見ない（K-098）", "leader_a", {"ippan_a1"})
    expect("課全体の課の主任（ライン 1）: 自分のラインの一般職を見て、隣のライン 2 の主任は見ない（K-098）", "ippan_a2", {"ippan_a1"})
    expect("課全体の課の課長代理は、どちらのラインの主任も見る", "dairi_a", {"ippan_a1", "leader_a", "ippan_a2"})
    database.execute("UPDATE users SET role_title = '課長代理' WHERE id = ?", (uid("ippan_a2"),))
    database.execute("UPDATE department_reviewers SET team_id = ? WHERE department_id = ? AND user_id = ?", (team_two, department_id, uid("ippan_a2")))
    for login_id in ("leader_a", "ippan_a2", "dairi_a"):
        clients.pop(login_id, None)

    # 元に戻す（テストデータの A ライン: 主任 leader_a が担当、一般職 ippan_a1・ippan_a2 が所属）
    database.execute("UPDATE users SET team_id = NULL WHERE id = ?", (uid("leader_a"),))
    database.execute("UPDATE users SET team_id = ? WHERE id IN (?, ?)", (seed_team_id, uid("ippan_a1"), uid("ippan_a2")))
    database.execute("UPDATE department_reviewers SET team_id = NULL WHERE department_id = ?", (department_id,))
    database.execute("UPDATE department_reviewers SET team_id = ? WHERE department_id = ? AND user_id = ?", (seed_team_id, department_id, uid("leader_a")))
    database.execute("DELETE FROM department_reviewers WHERE department_id = ? AND user_id = ?", (department_id, uid("ippan_a2")))
    database.execute("UPDATE users SET role_title = '一般' WHERE id = ?", (uid("ippan_a2"),))

    return summary()


if __name__ == "__main__":
    sys.exit(main())

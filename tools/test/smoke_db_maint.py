#!/usr/bin/env python3
"""ライトプラン（SSH なし）での DB の保守（G-28 §10・K-084。ローカル検証環境専用。dev_seed.php の直後に実行する）。

- 端末の道具（tools/lib/db_maint.php）で鍵を作り、画面で登録する（パスワードと 2 段階認証の 6 桁のコード）
- メンテナンス中にすると、DB の暗号化した写し（.rkx）ができる。道具で開いて直し、取り込みのファイル（.rki）を作って上げる
- 画面で確かめて反映する。写しのあとの記録・ログインの状態は引き継ぐ。元に戻すで戻る
- 署名の書き換え・同じ写しから 2 回・写しのあとのサーバーの変更・DB の形の違いは止める
- DB の形を新しくするボタン・サーバーに控えを作るボタン・鍵の取り消し・ホームの知らせ・システム管理者だけ
- 補佐（開発担当）の保守（K-091）: 3 つの画面（システム管理者・補佐（開発担当）・ふつうの補佐）、鍵の承認待ち・承認、保守の承認（14 日）・取り消し・期限、
  承認があるときだけの作業（写し・取り込み・元に戻す）、承認が無い・切れた・取り消したときは止める

    php tools/test/dev_seed.php --yes
    python3 tools/test/smoke_db_maint.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
"""
import argparse
import datetime
import glob
import json
import os
import re
import shutil
import sqlite3
import subprocess
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from lib_http import check, csrf, login, section, summary, totp, without_phrase_markup  # noqa: E402

REPOSITORY_ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", ".."))
MAINTENANCE_DIRECTORY = os.path.join(REPOSITORY_ROOT, "app", "maintenance")
TOOL_PATH = os.path.join(REPOSITORY_ROOT, "tools", "lib", "db_maint.php")


def main():
    argument_parser = argparse.ArgumentParser()
    argument_parser.add_argument("--base", default="http://127.0.0.1:8000")
    argument_parser.add_argument("--db", required=True)
    argument_parser.add_argument("--php", default=os.environ.get("PHP_BIN", "php"))
    arguments = argument_parser.parse_args()
    test_dir = os.path.dirname(os.path.abspath(__file__))
    users = json.load(open(os.path.join(test_dir, "output_dev_users.json"), encoding="utf-8"))["users"]
    work_directory = os.path.join(test_dir, "output", "db_maint")
    shutil.rmtree(work_directory, ignore_errors=True)
    os.makedirs(work_directory)
    os.makedirs(MAINTENANCE_DIRECTORY, exist_ok=True)
    for leftover_path in glob.glob(os.path.join(MAINTENANCE_DIRECTORY, "*")):
        if os.path.isfile(leftover_path):
            os.remove(leftover_path)
    passphrase_path = os.path.join(work_directory, "passphrase.txt")
    with open(passphrase_path, "w", encoding="utf-8") as passphrase_file:
        passphrase_file.write("test-passphrase-for-db-maint")   # 検証の値（本番の合言葉ではない）
    key_path = os.path.join(work_directory, "test.rkmkey")
    database_holder = {"connection": sqlite3.connect(arguments.db, timeout=10, isolation_level=None)}
    clients = {}

    def database():
        if database_holder["connection"] is None:
            database_holder["connection"] = sqlite3.connect(arguments.db, timeout=10, isolation_level=None)
        return database_holder["connection"]

    def release_database():
        # Windows では、開いている DB のファイルを入れ替えられないので、入れ替えの前に閉じる
        if database_holder["connection"] is not None:
            database_holder["connection"].close()
            database_holder["connection"] = None

    def one(sql, *values):
        row = database().execute(sql, values).fetchone()
        return row[0] if row else None

    def client_of(login_id):
        if login_id not in clients:
            clients[login_id] = login(arguments.base, login_id, users[login_id])
        return clients[login_id]

    def page(login_id, path="/admin/db_maint.php"):
        status_code, _, page_html = client_of(login_id).get(path)
        return status_code, without_phrase_markup(page_html)

    def post(login_id, values, path="/admin/db_maint.php", reauth=False, password=None, code=None):
        _, _, page_html = client_of(login_id).get(path)
        form_values = dict(values, csrf_token=csrf(page_html), request_key=os.urandom(16).hex())
        if reauth:
            # 同じ 30 秒の中で何度も入れ直すため。DB の入れ替えの前に閉じた接続を開き直さないよう、その場限りの接続で行う
            short_connection = sqlite3.connect(arguments.db, timeout=10, isolation_level=None)
            short_connection.execute("UPDATE users SET totp_last_step = NULL WHERE id = ?", (users[login_id]["id"],))
            short_connection.close()
            form_values["operator_password"] = users[login_id]["password"] if password is None else password
            form_values["operator_code"] = totp(users[login_id]["totp"]) if code is None else code
        status_code, location, response_html = client_of(login_id).post(path, form_values)
        if location:
            status_code, _, response_html = client_of(login_id).get(location)
        return status_code, without_phrase_markup(response_html)

    def tool(*tool_arguments):
        completed = subprocess.run([arguments.php, TOOL_PATH] + list(tool_arguments), cwd=REPOSITORY_ROOT, stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
        return completed.returncode, completed.stdout.decode("utf-8", "replace")

    def files(extension):
        return sorted(glob.glob(os.path.join(MAINTENANCE_DIRECTORY, "*." + extension)))

    def start_maintenance():
        until_text = (datetime.datetime.now() + datetime.timedelta(hours=1)).strftime("%Y-%m-%dT%H:%M")
        return post("admin01", {"action": "maintenance_start", "until": until_text, "message": "DB の保守"}, path="/admin/index.php")

    def open_and_seal(export_path, change_sql, note_text="検証の直し"):
        work_path = os.path.join(work_directory, os.path.basename(export_path).replace(".rkx", "_%d.sqlite" % len(os.listdir(work_directory))))
        return_code, output_text = tool("open", export_path, "--key", key_path, "--out", work_path, "--passphrase-file", passphrase_path)
        if return_code != 0:
            return None, output_text
        work_database = sqlite3.connect(work_path, isolation_level=None)
        for sql_text in change_sql:
            work_database.execute(sql_text)
        work_database.close()
        import_path = os.path.join(work_directory, "import_%d.rki" % len(os.listdir(work_directory)))
        return_code, output_text = tool("seal", work_path, "--from", export_path, "--key", key_path, "--note", note_text, "--out", import_path, "--passphrase-file", passphrase_path)
        return (import_path if return_code == 0 else None), output_text

    def upload(import_path):
        target_path = os.path.join(MAINTENANCE_DIRECTORY, os.path.basename(import_path))
        shutil.copy(import_path, target_path)
        return os.path.basename(import_path)

    department_id = one("SELECT id FROM departments WHERE is_active = 1 ORDER BY id LIMIT 1")
    original_name = one("SELECT name FROM departments WHERE id = ?", department_id)

    section("G-28", "この版を初めて上げた直後（保守の表がまだ無い）: DB の形を新しくするだけを出す")
    for table_name in ("db_maint_events", "db_maint_exports", "db_maint_keys", "db_maint_approvals"):
        database().execute("DROP TABLE " + table_name)
    database().execute("ALTER TABLE support_reply_templates DROP COLUMN kind")   # あとから足した列が無い古い DB（足した列を画面に出す）
    status_code, page_html = page("admin01")
    check("表が無くても画面は開き、DB の形を新しくするだけを出す（ライトプランの migrate.php の代わり）", status_code == 200
          and 'value="migrate"' in page_html and "鍵を登録する" not in page_html, status_code)
    start_maintenance()
    status_code, page_html = post("admin01", {"action": "export"})
    check("表が無いうちは、ほかの操作はできない", status_code == 400 and "先に「DB の形を新しくする」を押してください" in page_html, status_code)
    status_code, page_html = post("admin01", {"action": "migrate"}, reauth=True)
    check("DB の形を新しくすると、保守の表ができ、ふだんの画面になる", "DB の形を新しくしました" in page_html
          and one("SELECT COUNT(*) FROM sqlite_master WHERE name IN ('db_maint_keys', 'db_maint_exports', 'db_maint_events')") == 3 and "鍵を登録する" in page_html)
    check("DB の形を新しくすると、足した列を画面に出す", "<li>support_reply_templates.kind を追加</li>" in page_html)
    # 表の作り直し（migrate.php と同じ）も、画面のボタンで流す（前は流していなかった）。古い形の保守の記録の表を置いて確かめる
    database().execute("DROP TABLE db_maint_events")
    database().execute("CREATE TABLE db_maint_events (id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL CHECK (kind IN ('key_add', 'key_revoke', 'export', 'migrate', 'backup', 'import', 'revert')),"
                       " user_id INTEGER REFERENCES users(id), detail TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL)")
    database().execute("INSERT INTO db_maint_events (kind, user_id, detail, created_at) VALUES ('backup', NULL, '古い形の行', datetime('now'))")
    status_code, page_html = post("admin01", {"action": "migrate"}, reauth=True)
    check("画面の「DB の形を新しくする」でも、表の作り直しを流す（保守の記録の種類を足す。行は残る）", "db_maint_events の種類に" in page_html
          and "approval_grant" in (one("SELECT sql FROM sqlite_master WHERE name = 'db_maint_events'") or "")
          and one("SELECT COUNT(*) FROM db_maint_events WHERE detail = '古い形の行'") == 1, re.findall(r"<li>[^<]*</li>", page_html)[:4])
    post("admin01", {"action": "maintenance_end"}, path="/admin/index.php")

    section("G-28", "DB の保守（K-084）: 使える人と、メンテナンス中だけの操作")
    for login_id in ("hosa01", "kacho_a", "ippan_a1"):
        check("システム管理者でない人は開けない: " + login_id, page(login_id)[0] == 403)
    status_code, page_html = page("admin01")
    check("システム管理者は開ける・メニューに出る", status_code == 200 and "鍵を登録する" in page_html and "/admin/db_maint.php" in page("admin01", "/index.php")[1])
    check("ほかの人のメニューには出ない", "/admin/db_maint.php" not in page("hosa01", "/index.php")[1])
    status_code, page_html = post("admin01", {"action": "export"})
    check("メンテナンス中でなければ、写しを作れない", status_code == 400 and "メンテナンス中にしてから" in page_html, status_code)
    status_code, page_html = post("admin01", {"action": "unknown"})
    check("知らない操作は断る（400）", status_code == 400, status_code)
    database().execute("UPDATE db_maint_events SET created_at = '2000-01-01 00:00:00'")
    check("直近 7 日の保守の記録が無いときは、そう出る", re.search(r"直近 7 日の保守の記録</h2>\s*<p>ありません。</p>", page("admin01")[1]) is not None)

    section("G-28", "鍵を作って登録する")
    return_code, keygen_output = tool("keygen", "--out", key_path, "--label", "検証の端末", "--passphrase-file", passphrase_path)
    public_key_found = re.search(r"(rkm1:\S+)", keygen_output)
    fingerprint_found = re.search(r"見比べる文字: ([0-9A-F-]{19})", keygen_output)
    check("道具の keygen で鍵ができ、公開鍵と見比べる文字が出る", return_code == 0 and public_key_found is not None and fingerprint_found is not None, keygen_output[:200])
    return_code, keygen_output = tool("keygen", "--out", os.path.join(work_directory, "short.rkmkey"), "--label", "x", "--passphrase-file", os.path.join(work_directory, "short.txt"))
    check("短い合言葉は断る（または合言葉のファイルが無いと止まる）", return_code != 0)
    with open(os.path.join(work_directory, "short.txt"), "w", encoding="utf-8") as short_file:
        short_file.write("short")
    return_code, keygen_output = tool("keygen", "--out", os.path.join(work_directory, "short.rkmkey"), "--label", "x", "--passphrase-file", os.path.join(work_directory, "short.txt"))
    check("12 文字より短い合言葉は断る", return_code != 0 and "12 文字以上" in keygen_output)
    public_key_text = public_key_found.group(1) if public_key_found else ""
    status_code, page_html = post("admin01", {"action": "key_add", "label": "検証の端末", "public_key": public_key_text}, reauth=True, password="wrong-password")
    check("パスワードが違うと登録しない", "パスワードが違います" in page_html and one("SELECT COUNT(*) FROM db_maint_keys") == 0)
    status_code, page_html = post("admin01", {"action": "key_add", "label": "検証の端末", "public_key": public_key_text}, reauth=True, code="ab12cd34ef")
    check("予備のコードでは登録しない（6 桁のコードだけ）", "予備のコードは使えません" in page_html and one("SELECT COUNT(*) FROM db_maint_keys") == 0)
    wrong_code = "%06d" % ((int(totp(users["admin01"]["totp"])) + 500000) % 1000000)
    status_code, page_html = post("admin01", {"action": "key_add", "label": "検証の端末", "public_key": public_key_text}, reauth=True, code=wrong_code)
    check("6 桁でも違うコードでは登録しない", "2 段階認証のコードが違います" in page_html and one("SELECT COUNT(*) FROM db_maint_keys") == 0)
    status_code, page_html = post("admin01", {"action": "key_add", "label": "検証の端末", "public_key": "rkm1:abc"}, reauth=True)
    check("形の違う公開鍵は断る", "公開鍵の形が違います" in page_html and one("SELECT COUNT(*) FROM db_maint_keys") == 0)
    status_code, page_html = post("admin01", {"action": "key_add", "label": "検証の端末", "public_key": public_key_text}, reauth=True)
    check("登録すると、道具と同じ見比べる文字が画面に出る", fingerprint_found is not None and fingerprint_found.group(1) in page_html and one("SELECT COUNT(*) FROM db_maint_keys WHERE revoked_at IS NULL") == 1)
    status_code, page_html = post("admin01", {"action": "key_add", "label": "検証の端末", "public_key": public_key_text}, reauth=True)
    check("同じ鍵は 2 回登録しない", "もう登録されています" in page_html and one("SELECT COUNT(*) FROM db_maint_keys") == 1)

    section("G-28", "メンテナンス中にすると写しができ、道具で開いて直し、取り込む")
    status_code, page_html = start_maintenance()
    check("メンテナンス中にすると、鍵があれば写しを自動で作る", len(files("rkx")) == 1 and ".rkx を作りました" in page_html, files("rkx"))
    export_path = files("rkx")[-1] if files("rkx") else ""
    page("admin01")   # 写しのあとの閲覧（記録が増える。取り込みを止めない・引き継ぐ）
    access_log_count_before_apply = one("SELECT COUNT(*) FROM access_logs")
    import_path, seal_output = open_and_seal(export_path, ["UPDATE departments SET name = name || '（保守で直した）' WHERE id = %d" % department_id])
    check("道具で写しを開き、直して、取り込みのファイルを作れる", import_path is not None, seal_output[-300:])
    return_code, open_output = tool("open", export_path, "--key", key_path, "--out", os.path.join(work_directory, "wrong.sqlite"), "--passphrase-file", os.path.join(work_directory, "short.txt"))
    check("合言葉が違うと開けない", return_code != 0 and "合言葉が違います" in open_output)
    import_name = upload(import_path) if import_path else ""
    status_code, page_html = post("admin01", {"action": "import_check", "file": import_name})
    check("確かめると、署名した鍵・もとにした写し・変わる中身（課・変わる 1 行・前と後）が出る", "取り込みの確かめ" in page_html and "課</strong>: 足す 0 行・消す 0 行・変わる 1 行" in page_html
          and "（保守で直した）" in page_html and "取り込めません" not in page_html, re.findall(r"<li>[^<]*</li>", page_html)[:5])
    check("確かめただけでは変わらない", one("SELECT name FROM departments WHERE id = ?", department_id) == original_name)
    status_code, page_html = post("admin01", {"action": "import_apply", "file": import_name}, reauth=True, password="wrong-password")
    check("反映はパスワードが違うと行わない", "パスワードが違います" in page_html and one("SELECT name FROM departments WHERE id = ?", department_id) == original_name)
    release_database()
    status_code, page_html = post("admin01", {"action": "import_apply", "file": import_name}, reauth=True)
    check("反映すると、直した中身が入る", one("SELECT name FROM departments WHERE id = ?", department_id) == original_name + "（保守で直した）" and "取り込みました" in page_html)
    check("写しのあとの記録は消えずに引き継ぐ", one("SELECT COUNT(*) FROM access_logs") >= access_log_count_before_apply)
    check("取り込んだあとも、ログインしたまま使える（ログインの状態を引き継ぐ）", page("admin01")[0] == 200)
    check("取り込む前の DB を控えに残す", len(glob.glob(os.path.join(REPOSITORY_ROOT, "app", "backups", "before_import_*.sqlite"))) >= 1)
    check("取り込んだファイルは done へ移る・写しに取り込んだ印", import_name not in [os.path.basename(path) for path in files("rki")]
          and one("SELECT imported_at FROM db_maint_exports ORDER BY id DESC LIMIT 1") is not None)

    section("G-28", "取り込めないもの")
    second_import_path, _ = open_and_seal(export_path, ["UPDATE departments SET name = 'x' WHERE id = %d" % department_id])
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(second_import_path)})
    check("同じ写しから 2 回は取り込めない", "もう取り込みました" in page_html)
    status_code, page_html = post("admin01", {"action": "export"})
    new_export_path = files("rkx")[-1]
    tampered_path, _ = open_and_seal(new_export_path, ["UPDATE departments SET name = 'y' WHERE id = %d" % department_id])
    with open(tampered_path, "rb") as tampered_file:
        tampered_bytes = bytearray(tampered_file.read())
    tampered_bytes[-1] ^= 1
    with open(tampered_path, "wb") as tampered_file:
        tampered_file.write(bytes(tampered_bytes))
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(tampered_path)})
    check("書き換えたファイルは、署名が合わず取り込めない", "署名が合いません" in page_html)
    schema_path, _ = open_and_seal(new_export_path, ["ALTER TABLE departments ADD COLUMN extra_column TEXT"])
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(schema_path)})
    check("DB の形が違うものは取り込めない（DB の形はボタンで新しくする）", "DB の形が今の DB と違います" in page_html)
    no_change_path, _ = open_and_seal(new_export_path, [])
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(no_change_path)})
    check("何も直していないファイルは「変わる行はありません」と出る", "変わる行はありません" in page_html and "取り込めません" not in page_html)
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(second_import_path)})
    check("前の写しから作ったファイルは、新しい写しがあるので取り込めない", "もとにした写しより新しい写しがあります" in page_html)
    with open(os.path.join(MAINTENANCE_DIRECTORY, "garbage.rki"), "wb") as garbage_file:
        garbage_file.write(b"not an import file")
    status_code, page_html = post("admin01", {"action": "import_check", "file": "garbage.rki"})
    check("取り込みの形でないファイルは、読めない理由を出す", "取り込みのファイルではありません" in page_html)

    # 道具を通さずに作った取り込みのファイル（道具は壊れた DB を封じないが、サーバーでも確かめる）。署名は登録した鍵で行う
    raw_builder_path = os.path.join(work_directory, "build_raw_import.php")
    with open(raw_builder_path, "w", encoding="utf-8") as builder_file:
        builder_file.write("<?php require %s;\n" % json.dumps(os.path.join(REPOSITORY_ROOT, "app", "lib", "db_maint_format.php").replace(os.sep, "/"))
                           + "[, $exportPath, $keyPath, $passphrasePath, $databasePath, $outputPath] = $argv;\n"
                           + "$export = db_maint_read_export((string) file_get_contents($exportPath));\n"
                           + "$keyFile = db_maint_read_key_file((string) file_get_contents($keyPath));\n"
                           + "$secret = db_maint_unlock_key_file($keyFile, trim((string) file_get_contents($passphrasePath)));\n"
                           + "file_put_contents($outputPath, db_maint_build_import((string) file_get_contents($databasePath), (string) $export['header']['export_code'],"
                           + " (string) $export['header']['server_pub'], $secret['sign_private'], $keyFile['key_id'], '道具を通さない', date('Y-m-d H:i:s')));\n")

    def raw_import(database_path):
        output_path = database_path.replace(".sqlite", ".rki")
        subprocess.run([arguments.php, raw_builder_path, new_export_path, key_path, passphrase_path, database_path, output_path], cwd=REPOSITORY_ROOT, check=True)
        return output_path

    broken_database_path = os.path.join(work_directory, "raw_broken.sqlite")
    broken_database = sqlite3.connect(broken_database_path, isolation_level=None)
    broken_database.execute("CREATE TABLE t (a TEXT)")
    broken_database.execute("CREATE INDEX ix_t ON t (a)")
    for row_number in range(400):
        broken_database.execute("INSERT INTO t VALUES (?)", ("value-%05d" % row_number,))
    broken_database.close()
    with open(broken_database_path, "r+b") as broken_file:   # 表の 3 ページ目の中ほどを書き換える（索引と中身が合わなくなる）
        broken_file.seek(3 * 4096 + 2000)
        original_bytes = broken_file.read(2)
        broken_file.seek(3 * 4096 + 2000)
        broken_file.write(bytes(value ^ 0xFF for value in original_bytes))
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(raw_import(broken_database_path))})
    check("中身の壊れた DB は取り込めない", "取り込む DB が壊れています" in page_html, re.findall(r"<li>[^<]*</li>", page_html)[:3])
    orphan_database_path = os.path.join(work_directory, "raw_orphan.sqlite")
    orphan_database = sqlite3.connect(orphan_database_path, isolation_level=None)
    orphan_database.execute("CREATE TABLE parent_rows (id INTEGER PRIMARY KEY)")
    orphan_database.execute("CREATE TABLE child_rows (parent_id INTEGER REFERENCES parent_rows(id))")
    orphan_database.executemany("INSERT INTO child_rows VALUES (?)", [(row_number,) for row_number in range(1, 2001)])
    orphan_database.close()
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(raw_import(orphan_database_path))})
    check("つながりの切れた行が今の DB より多いものは取り込めない", "つながりの切れた行が" in page_html)

    new_export_code = os.path.basename(new_export_path)[:-len(".rkx")]
    database().execute("UPDATE db_maint_exports SET export_code = export_code || '-moved' WHERE export_code = ?", (new_export_code,))
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(no_change_path)})
    check("もとにした写しがサーバーの記録に無いものは取り込めない", "もとにした写しが、このサーバーの記録にありません" in page_html)
    database().execute("UPDATE db_maint_exports SET export_code = ? WHERE export_code = ?", (new_export_code, new_export_code + "-moved"))
    changed_path, _ = open_and_seal(new_export_path, ["UPDATE departments SET name = 'z' WHERE id = %d" % department_id])
    database().execute("UPDATE projects SET alias = alias || '（写しのあと）' WHERE id = (SELECT MIN(id) FROM projects)")
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(changed_path)})
    check("写しのあとでサーバーの DB が変わっていたら取り込めない（どの表かを出す）", "写しを作ったあとで、サーバーの「案件」が変わっています" in page_html)
    status_code, page_html = post("admin01", {"action": "import_apply", "file": os.path.basename(changed_path)}, reauth=True)
    check("反映も同じ理由で止める", one("SELECT name FROM departments WHERE id = ?", department_id) == original_name + "（保守で直した）")
    status_code, page_html = post("admin01", {"action": "import_check", "file": "../../config/config.php"})
    check("場所の違うファイル名は断る", "見つかりません" in page_html)

    # サーバーの保守の鍵（app/keys/maint_server.pem）: 無ければ初めて使うときに作る。作り直すと、前の鍵あてのファイルは開けない
    server_key_path = os.path.join(REPOSITORY_ROOT, "app", "keys", "maint_server.pem")
    saved_server_key_path = os.path.join(work_directory, "saved_maint_server.pem")
    shutil.move(server_key_path, saved_server_key_path)
    try:
        status_code, page_html = post("admin01", {"action": "export"})
        check("サーバーの保守の鍵が無ければ、写しを作るときに作る", os.path.isfile(server_key_path) and ".rkx を作りました" in page_html)
        status_code, page_html = post("admin01", {"action": "import_check", "file": upload(changed_path)})
        check("前のサーバーの鍵あてのファイルは開かない（別のサーバーの写しから作ったもの）", "このサーバーあてのファイルではありません" in page_html)
        with open(server_key_path, "rb") as server_key_file:
            new_server_key_bytes = server_key_file.read()
        with open(server_key_path, "wb") as server_key_file:
            server_key_file.write(b"broken")
        status_code, _ = post("admin01", {"action": "export"})
        check("サーバーの保守の鍵が読めなければ、写しを作らない（エラーの画面）", status_code == 500 and len(files("rkx")) <= 3, status_code)
        post("admin01", {"action": "maintenance_end"}, path="/admin/index.php")
        status_code, page_html = start_maintenance()
        check("メンテナンス中にするときに写しを作れなければ、そう出す（メンテナンス中にはなる）",
              "DB の写しを作れませんでした" in page_html and one("SELECT COUNT(*) FROM app_state WHERE name = 'maintenance'") == 1, status_code)
        with open(server_key_path, "wb") as server_key_file:
            server_key_file.write(new_server_key_bytes)
        for _ in range(2):
            post("admin01", {"action": "export"})
    finally:
        shutil.move(saved_server_key_path, server_key_path)

    section("G-28", "元に戻す・DB の形・控え")
    release_database()
    status_code, page_html = post("admin01", {"action": "revert"}, reauth=True)
    check("元に戻すと、取り込む前の中身に戻る", one("SELECT name FROM departments WHERE id = ?", department_id) == original_name and "戻しました" in page_html)
    check("戻したあとも、ログインしたまま使える", page("admin01")[0] == 200)
    unused_backup_list = glob.glob(os.path.join(REPOSITORY_ROOT, "app", "backups", "before_import_*.sqlite"))
    for unused_backup_path in unused_backup_list:
        shutil.move(unused_backup_path, unused_backup_path + ".aside")
    try:
        status_code, page_html = post("admin01", {"action": "revert"}, reauth=True)
        check("戻せる控えが無ければ、そう出る", "戻せる控えがありません" in page_html)
    finally:
        for unused_backup_path in unused_backup_list:
            shutil.move(unused_backup_path + ".aside", unused_backup_path)
    status_code, page_html = post("admin01", {"action": "migrate"}, reauth=True)
    check("DB の形を新しくするボタン（変える所がなければ、そう出る）", "DB の形を新しくしました" in page_html and one("SELECT COUNT(*) FROM db_maint_events WHERE kind = 'migrate'") == 2)
    # 同じ秒に控えがもうあるときは、番号を付けた名前で作る（その秒と続く数秒の名前を先に置いておく）
    placeholder_backup_list = []
    for second_offset in range(-1, 6):
        placeholder_name = "reports_" + (datetime.datetime.now() + datetime.timedelta(seconds=second_offset)).strftime("%Y%m%d_%H%M%S") + ".sqlite"
        placeholder_path = os.path.join(REPOSITORY_ROOT, "app", "backups", placeholder_name)
        if not os.path.exists(placeholder_path):
            open(placeholder_path, "wb").close()
            placeholder_backup_list.append(placeholder_path)
    status_code, page_html = post("admin01", {"action": "backup"})
    numbered_backup_list = [path for path in glob.glob(os.path.join(REPOSITORY_ROOT, "app", "backups", "reports_*_2.sqlite")) if os.path.getsize(path) > 0]
    check("同じ秒に控えがもうあれば、番号を付けた名前で作る（上書きしない）", len(numbered_backup_list) >= 1, numbered_backup_list)
    for placeholder_path in placeholder_backup_list:
        if os.path.exists(placeholder_path) and os.path.getsize(placeholder_path) == 0:
            os.remove(placeholder_path)
    created_backup_name = re.search(r"サーバーに控えを作りました（([^）]+)）", page_html)
    check("サーバーに控えを作るボタン（作った控えの名前を出し、そのファイルがある）", created_backup_name is not None
          and os.path.isfile(os.path.join(REPOSITORY_ROOT, "app", "backups", created_backup_name.group(1))), status_code)
    check("サーバーに残す写しは 3 つまで", len(files("rkx")) <= 3)
    check("管理のトップに、最後のバックアップの日時と数が出る", re.search(r"最後のバックアップ</span><span>\s*[^<]+（\d+ 個）", page("admin01", "/admin/index.php")[1]) is not None)
    old_backup_time = time.time() - 60 * 86400
    for backup_path in glob.glob(os.path.join(REPOSITORY_ROOT, "app", "backups", "*.sqlite")):
        os.utime(backup_path, (old_backup_time, old_backup_time))
    check("古いバックアップしかなければ、管理のトップに「〇 日より前」の印を出す", "日より前</span>" in page("admin01", "/admin/index.php")[1])

    section("G-03", "保守の知らせと、鍵の取り消し")
    home_html = page("hosa01", "/index.php")[1]
    check("管理者・補佐のホームに、直近の保守が出る", "DB の保守が行われました" in home_html and "に戻した" in home_html)   # 直近の 5 件（元に戻す・控えなど）
    check("ふつうの人のホームには出ない", "DB の保守が行われました" not in page("kacho_a", "/index.php")[1])
    key_row_id = one("SELECT id FROM db_maint_keys WHERE revoked_at IS NULL")
    status_code, page_html = post("admin01", {"action": "key_revoke", "key_id": str(key_row_id)}, reauth=True)
    check("鍵を取り消せる", one("SELECT COUNT(*) FROM db_maint_keys WHERE revoked_at IS NULL") == 0 and "鍵を取り消しました" in page_html)
    status_code, _ = post("admin01", {"action": "key_revoke", "key_id": str(key_row_id)}, reauth=True)
    check("取り消した鍵・無い鍵は取り消せない（404）", status_code == 404, status_code)
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(no_change_path)})
    check("取り消した鍵で署名したファイルは取り込めない", "署名した鍵が、登録された有効な鍵ではありません" in page_html)
    status_code, page_html = post("admin01", {"action": "export"})
    check("鍵が無ければ写しを作れない", "鍵が登録されていないので" in page_html)
    check("保守の操作を記録に残す", one("SELECT COUNT(*) FROM access_logs WHERE target LIKE 'db_maint:%'") >= 6)

    # ---- 補佐（開発担当）の保守（K-091。K-079 の第 2 段） ----
    section("G-28", "補佐（開発担当）の保守: 3 つの画面と、使える人")
    lead_id, deputy_id = users["hosa01"]["id"], users["ippan_b1"]["id"]
    database().execute("UPDATE users SET is_admin_deputy_lead = 1 WHERE id = ?", (lead_id,))   # hosa01 を補佐（開発担当）に
    database().execute("UPDATE users SET department_id = NULL, team_id = NULL, is_admin_deputy = 1 WHERE id = ?", (deputy_id,))   # ippan_b1 をふつうの補佐に（承認する人。補佐は課を持たない。K-096）
    for login_id in ("hosa01", "ippan_b1"):
        clients.pop(login_id, None)
    lead_path, deputy_path = "/admin/db_maint_lead.php", "/admin/db_maint_deputy.php"
    status_code, lead_html = page("hosa01", lead_path)
    check("補佐（開発担当）は「DB の保守（補佐（開発担当））」を開け、メニューに出る", status_code == 200 and "DB の保守（補佐（開発担当））" in lead_html
          and lead_path in page("hosa01", "/index.php")[1])
    check("承認が無いうちは、そう出て、作業の節を出さない（鍵の登録は出る）", "保守の承認がありません" in lead_html and 'value="export"' not in lead_html and "鍵を登録する" in lead_html)
    status_code, deputy_html = page("ippan_b1", deputy_path)
    check("ふつうの補佐は「DB の保守（補佐）」を開け、メニューに出る（承認の節だけ）", status_code == 200 and "補佐（開発担当）の保守の承認" in deputy_html
          and 'value="export"' not in deputy_html and "鍵を登録する" not in deputy_html and deputy_path in page("ippan_b1", "/index.php")[1])
    for login_id, path in (("hosa01", "/admin/db_maint.php"), ("hosa01", deputy_path), ("ippan_b1", "/admin/db_maint.php"), ("ippan_b1", lead_path),
                           ("admin01", lead_path), ("admin01", deputy_path)):
        check("ほかの人の画面は開けない（403）: %s %s" % (login_id, path), page(login_id, path)[0] == 403)
    # DB の参考情報（K-092）: 承認が無くても見られる。数と大きさだけで、行の中身は出さない
    user_count = one("SELECT COUNT(*) FROM users")
    reference_match = re.search(r"<td>利用者</td><td><code>users</code></td><td>([\d,]+)</td>", lead_html)
    check("補佐（開発担当）の画面に DB の参考情報（DB の大きさ・SQLite の版・表ごとの行数）。承認が無くても見られる", "DB の参考情報" in lead_html and "SQLite の版" in lead_html
          and reference_match is not None and int(reference_match.group(1).replace(",", "")) == user_count, reference_match.group(1) if reference_match else None)
    department_names = [row[0] for row in database().execute("SELECT name FROM departments")]
    reference_section = lead_html[lead_html.find("DB の参考情報"):lead_html.find("直近 7 日の保守の記録")]
    check("DB の参考情報には、行の中身（課の名前など）を出さない", reference_section != "" and not any(name in reference_section for name in department_names))
    check("システム管理者の画面にも DB の参考情報、ふつうの補佐の画面には出さない", "DB の参考情報" in page("admin01")[1] and "DB の参考情報" not in deputy_html)
    status_code, _ = post("hosa01", {"action": "export"}, path=lead_path)
    check("承認が無いと、補佐（開発担当）は写しを作れない（403）", status_code == 403, status_code)
    status_code, _ = post("hosa01", {"action": "approval_grant"}, path=lead_path, reauth=True)
    check("補佐（開発担当）は、自分に承認を出せない（403）", status_code == 403 and one("SELECT COUNT(*) FROM db_maint_approvals") == 0, status_code)
    status_code, _ = post("ippan_b1", {"action": "export"}, path=deputy_path)
    check("ふつうの補佐は作業できない（403）", status_code == 403, status_code)

    section("G-28", "補佐（開発担当）の鍵: 承認待ち → 承認")
    lead_key_path = os.path.join(work_directory, "lead.rkmkey")
    return_code, keygen_output = tool("keygen", "--out", lead_key_path, "--label", "開発の端末", "--passphrase-file", passphrase_path)
    lead_public_key = re.search(r"(rkm1:\S+)", keygen_output)
    lead_fingerprint = re.search(r"見比べる文字: ([0-9A-F-]{19})", keygen_output)
    status_code, lead_html = post("hosa01", {"action": "key_add", "label": "開発の端末", "public_key": lead_public_key.group(1) if lead_public_key else ""}, path=lead_path, reauth=True)
    lead_key_row_id = one("SELECT id FROM db_maint_keys WHERE user_id = ? AND revoked_at IS NULL", lead_id)
    check("補佐（開発担当）が鍵を登録すると、承認待ちになる（見比べる文字を出す）", lead_key_row_id is not None and one("SELECT approved_at FROM db_maint_keys WHERE id = ?", lead_key_row_id) is None
          and "承認待ち" in lead_html and lead_fingerprint is not None and lead_fingerprint.group(1) in lead_html, status_code)
    check("承認待ちの鍵は、写しを読める鍵に入らない", one("SELECT COUNT(*) FROM db_maint_keys WHERE approved_at IS NOT NULL AND revoked_at IS NULL") == 0)
    deputy_home_html = page("ippan_b1", "/index.php")[1]
    check("承認する人のホームに、承認待ちの鍵の知らせ（1 件）", "承認を待っています（1 件）" in deputy_home_html and deputy_path in deputy_home_html)
    check("ほかの人のホームには出ない", "承認を待っています" not in page("kacho_a", "/index.php")[1])
    status_code, deputy_html = page("ippan_b1", deputy_path)
    check("ふつうの補佐の画面に、承認待ちの鍵と見比べる文字", lead_fingerprint is not None and lead_fingerprint.group(1) in deputy_html and 'value="key_approve"' in deputy_html)
    status_code, deputy_html = post("ippan_b1", {"action": "key_approve", "key_id": str(lead_key_row_id)}, path=deputy_path, reauth=True, password="wrong-password")
    check("承認はパスワードが違うと行わない", "パスワードが違います" in deputy_html and one("SELECT approved_at FROM db_maint_keys WHERE id = ?", lead_key_row_id) is None)
    status_code, deputy_html = post("ippan_b1", {"action": "key_approve", "key_id": str(lead_key_row_id)}, path=deputy_path, reauth=True)
    check("ふつうの補佐が鍵を承認できる（承認した人を残す）", one("SELECT approved_by FROM db_maint_keys WHERE id = ?", lead_key_row_id) == deputy_id and "鍵を承認しました" in deputy_html)
    status_code, _ = post("ippan_b1", {"action": "key_approve", "key_id": str(lead_key_row_id)}, path=deputy_path, reauth=True)
    check("承認済みの鍵は、もう承認できない（404）", status_code == 404, status_code)
    check("鍵が承認済みでも、保守の承認が無ければ使えない（作業できない）", post("hosa01", {"action": "export"}, path=lead_path)[0] == 403)

    section("G-28", "保守の承認（14 日）と、承認があるときだけの作業")
    status_code, deputy_html = post("ippan_b1", {"action": "approval_grant"}, path=deputy_path, reauth=True)
    approval_row = database().execute("SELECT approved_by, expires_at, julianday(expires_at) - julianday(approved_at) FROM db_maint_approvals ORDER BY id DESC LIMIT 1").fetchone()
    check("ふつうの補佐が保守の承認を出せる（14 日）", approval_row is not None and approval_row[0] == deputy_id and abs(approval_row[2] - 14) < 0.01 and "保守の承認を出しました" in deputy_html,
          approval_row)
    status_code, lead_html = page("hosa01", lead_path)
    check("補佐（開発担当）の画面に、承認と期限が出て、作業の節が出る", "保守の承認があります" in lead_html and 'value="export"' in lead_html)
    status_code, lead_html = post("hosa01", {"action": "export"}, path=lead_path)
    lead_export_path = files("rkx")[-1] if files("rkx") else ""
    check("承認があると、補佐（開発担当）が写しを作れる", status_code == 200 and ".rkx を作りました" in lead_html and lead_export_path != "", status_code)
    lead_work_path = os.path.join(work_directory, "lead_open.sqlite")
    return_code, open_output = tool("open", lead_export_path, "--key", lead_key_path, "--out", lead_work_path, "--passphrase-file", passphrase_path)
    check("その写しは、補佐（開発担当）の鍵で開ける", return_code == 0, open_output[-200:])
    lead_import_path = os.path.join(work_directory, "lead_import.rki")
    work_connection = sqlite3.connect(lead_work_path, isolation_level=None)
    work_connection.execute("UPDATE departments SET name = name || '（開発担当が直した）' WHERE id = %d" % department_id)
    work_connection.close()
    return_code, seal_output = tool("seal", lead_work_path, "--from", lead_export_path, "--key", lead_key_path, "--note", "開発担当の直し", "--out", lead_import_path, "--passphrase-file", passphrase_path)
    lead_import_name = upload(lead_import_path) if return_code == 0 else ""
    status_code, lead_html = post("hosa01", {"action": "import_check", "file": lead_import_name}, path=lead_path)
    check("補佐（開発担当）の鍵で署名した取り込みを確かめられる", "取り込みの確かめ" in lead_html and "（開発担当が直した）" in lead_html and "取り込めません" not in lead_html)
    release_database()
    status_code, lead_html = post("hosa01", {"action": "import_apply", "file": lead_import_name}, path=lead_path, reauth=True)
    check("補佐（開発担当）が反映できる", one("SELECT name FROM departments WHERE id = ?", department_id) == original_name + "（開発担当が直した）" and "取り込みました" in lead_html)
    release_database()
    status_code, lead_html = post("hosa01", {"action": "revert"}, path=lead_path, reauth=True)
    check("補佐（開発担当）が元に戻せる", one("SELECT name FROM departments WHERE id = ?", department_id) == original_name and "戻しました" in lead_html)
    database().execute("UPDATE db_maint_approvals SET expires_at = datetime('now', 'localtime', '+1 day') WHERE revoked_at IS NULL")
    check("承認の期限が近いと、補佐（開発担当）のホームに知らせる", "DB の保守の承認が、もうすぐ切れます" in page("hosa01", "/index.php")[1])

    section("G-28", "承認の取り消し・期限切れでは作業できない")
    status_code, admin_html = post("admin01", {"action": "approval_revoke"}, reauth=True)
    check("システム管理者が保守の承認を取り消せる", one("SELECT COUNT(*) FROM db_maint_approvals WHERE revoked_at IS NULL") == 0 and "保守の承認を取り消しました" in admin_html)
    check("取り消すと、補佐（開発担当）は作業できない（403）", post("hosa01", {"action": "export"}, path=lead_path)[0] == 403)
    status_code, admin_html = post("admin01", {"action": "export"})
    check("取り消すと、補佐（開発担当）の鍵は写しを読める鍵に入らない（ほかに鍵が無ければ写しを作れない）", "鍵が登録されていないので" in admin_html)
    status_code, admin_html = post("admin01", {"action": "approval_grant"}, reauth=True)
    check("システム管理者も保守の承認を出せる", one("SELECT approved_by FROM db_maint_approvals ORDER BY id DESC LIMIT 1") == users["admin01"]["id"])
    database().execute("UPDATE db_maint_approvals SET expires_at = '2000-01-01 00:00:00'")
    check("期限が切れると、補佐（開発担当）は作業できない（403）", post("hosa01", {"action": "export"}, path=lead_path)[0] == 403)
    check("期限が切れると、補佐（開発担当）の画面に「承認がありません」", "保守の承認がありません" in page("hosa01", lead_path)[1])
    check("承認の履歴（取り消し・期限切れ）が出る", "取り消し" in page("admin01")[1] and "期限切れ" in page("admin01")[1])
    status_code, _ = post("hosa01", {"action": "key_revoke", "key_id": str(key_row_id)}, path=lead_path, reauth=True)
    check("補佐（開発担当）は、ほかの人の鍵を取り消せない（404）", status_code == 404, status_code)
    status_code, lead_html = post("hosa01", {"action": "key_revoke", "key_id": str(lead_key_row_id)}, path=lead_path, reauth=True)
    check("補佐（開発担当）は、自分の鍵を止められる（承認が無くても）", one("SELECT revoked_at FROM db_maint_keys WHERE id = ?", lead_key_row_id) is not None and "鍵を取り消しました" in lead_html)
    check("鍵の承認・保守の承認・取り消しを、保守の記録に残す", one("SELECT COUNT(*) FROM db_maint_events WHERE kind IN ('key_approve', 'approval_grant', 'approval_revoke')") >= 4)
    post("admin01", {"action": "maintenance_end"}, path="/admin/index.php")
    for path in (lead_path, deputy_path):   # メンテナンス中は管理者・補佐のほかはログインできないので、終えてから確かめる
        check("管理者・補佐でない人は開けない（403）: " + path, page("kacho_b", path)[0] == 403)
    database().execute("UPDATE users SET is_admin_deputy_lead = 0 WHERE id = ?", (lead_id,))
    database().execute("UPDATE users SET is_admin_deputy = 0 WHERE id = ?", (deputy_id,))

    for leftover_path in glob.glob(os.path.join(MAINTENANCE_DIRECTORY, "*")):
        if os.path.isfile(leftover_path):
            os.remove(leftover_path)
    shutil.rmtree(os.path.join(MAINTENANCE_DIRECTORY, "done"), ignore_errors=True)
    return summary()


if __name__ == "__main__":
    sys.exit(main())

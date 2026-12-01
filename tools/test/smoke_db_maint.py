#!/usr/bin/env python3
"""ライトプラン（SSH なし）での DB の保守（G-28 §10・K-084。ローカル検証環境専用。dev_seed.php の直後に実行する）。

- 端末の道具（tools/lib/db_maint.php）で鍵を作り、画面で登録する（パスワードと 2 段階認証の 6 桁のコード）
- メンテナンス中にすると、DB の暗号化した写し（.rkx）ができる。道具で開いて直し、取り込みのファイル（.rki）を作って上げる
- 画面で確かめて反映する。写しのあとの記録・ログインの状態は引き継ぐ。元に戻すで戻る
- 署名の書き換え・同じ写しから 2 回・写しのあとのサーバーの変更・DB の形の違いは止める
- DB の形を新しくするボタン・サーバーに控えを作るボタン・鍵の取り消し・ホームの知らせ・システム管理者だけ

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
    for table_name in ("db_maint_events", "db_maint_exports", "db_maint_keys"):
        database().execute("DROP TABLE " + table_name)
    status_code, page_html = page("admin01")
    check("表が無くても画面は開き、DB の形を新しくするだけを出す（ライトプランの migrate.php の代わり）", status_code == 200
          and 'value="migrate"' in page_html and "鍵を登録する" not in page_html, status_code)
    start_maintenance()
    status_code, page_html = post("admin01", {"action": "export"})
    check("表が無いうちは、ほかの操作はできない", status_code == 400 and "先に「DB の形を新しくする」を押してください" in page_html, status_code)
    status_code, page_html = post("admin01", {"action": "migrate"}, reauth=True)
    check("DB の形を新しくすると、保守の表ができ、ふだんの画面になる", "DB の形を新しくしました" in page_html
          and one("SELECT COUNT(*) FROM sqlite_master WHERE name IN ('db_maint_keys', 'db_maint_exports', 'db_maint_events')") == 3 and "鍵を登録する" in page_html)
    post("admin01", {"action": "maintenance_end"}, path="/admin/index.php")

    section("G-28", "DB の保守（K-084）: 使える人と、メンテナンス中だけの操作")
    for login_id in ("hosa01", "kacho_a", "ippan_a1"):
        check("システム管理者でない人は開けない: " + login_id, page(login_id)[0] == 403)
    status_code, page_html = page("admin01")
    check("システム管理者は開ける・メニューに出る", status_code == 200 and "鍵を登録する" in page_html and "/admin/db_maint.php" in page("admin01", "/index.php")[1])
    check("ほかの人のメニューには出ない", "/admin/db_maint.php" not in page("hosa01", "/index.php")[1])
    status_code, page_html = post("admin01", {"action": "export"})
    check("メンテナンス中でなければ、写しを作れない", status_code == 400 and "メンテナンス中にしてから" in page_html, status_code)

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
    changed_path, _ = open_and_seal(new_export_path, ["UPDATE departments SET name = 'z' WHERE id = %d" % department_id])
    database().execute("UPDATE projects SET alias = alias || '（写しのあと）' WHERE id = (SELECT MIN(id) FROM projects)")
    status_code, page_html = post("admin01", {"action": "import_check", "file": upload(changed_path)})
    check("写しのあとでサーバーの DB が変わっていたら取り込めない（どの表かを出す）", "写しを作ったあとで、サーバーの「案件」が変わっています" in page_html)
    status_code, page_html = post("admin01", {"action": "import_apply", "file": os.path.basename(changed_path)}, reauth=True)
    check("反映も同じ理由で止める", one("SELECT name FROM departments WHERE id = ?", department_id) == original_name + "（保守で直した）")
    status_code, page_html = post("admin01", {"action": "import_check", "file": "../../config/config.php"})
    check("場所の違うファイル名は断る", "見つかりません" in page_html)

    section("G-28", "元に戻す・DB の形・控え")
    release_database()
    status_code, page_html = post("admin01", {"action": "revert"}, reauth=True)
    check("元に戻すと、取り込む前の中身に戻る", one("SELECT name FROM departments WHERE id = ?", department_id) == original_name and "戻しました" in page_html)
    check("戻したあとも、ログインしたまま使える", page("admin01")[0] == 200)
    status_code, page_html = post("admin01", {"action": "migrate"}, reauth=True)
    check("DB の形を新しくするボタン（変える所がなければ、そう出る）", "DB の形を新しくしました" in page_html and one("SELECT COUNT(*) FROM db_maint_events WHERE kind = 'migrate'") == 2)
    backup_count_before = len(glob.glob(os.path.join(REPOSITORY_ROOT, "app", "backups", "*.sqlite")))
    status_code, page_html = post("admin01", {"action": "backup"})
    check("サーバーに控えを作るボタン", "サーバーに控えを作りました" in page_html and len(glob.glob(os.path.join(REPOSITORY_ROOT, "app", "backups", "*.sqlite"))) >= backup_count_before)
    check("サーバーに残す写しは 3 つまで", len(files("rkx")) <= 3)

    section("G-03", "保守の知らせと、鍵の取り消し")
    home_html = page("hosa01", "/index.php")[1]
    check("管理者・補佐のホームに、直近の保守が出る", "DB の保守が行われました" in home_html and "取り込んだ" in home_html)
    check("ふつうの人のホームには出ない", "DB の保守が行われました" not in page("kacho_a", "/index.php")[1])
    key_row_id = one("SELECT id FROM db_maint_keys WHERE revoked_at IS NULL")
    status_code, page_html = post("admin01", {"action": "key_revoke", "key_id": str(key_row_id)}, reauth=True)
    check("鍵を取り消せる", one("SELECT COUNT(*) FROM db_maint_keys WHERE revoked_at IS NULL") == 0 and "鍵を取り消しました" in page_html)
    status_code, page_html = post("admin01", {"action": "export"})
    check("鍵が無ければ写しを作れない", "鍵が登録されていないので" in page_html)
    check("保守の操作を記録に残す", one("SELECT COUNT(*) FROM access_logs WHERE target LIKE 'db_maint:%'") >= 6)
    post("admin01", {"action": "maintenance_end"}, path="/admin/index.php")

    for leftover_path in glob.glob(os.path.join(MAINTENANCE_DIRECTORY, "*")):
        if os.path.isfile(leftover_path):
            os.remove(leftover_path)
    shutil.rmtree(os.path.join(MAINTENANCE_DIRECTORY, "done"), ignore_errors=True)
    return summary()


if __name__ == "__main__":
    sys.exit(main())

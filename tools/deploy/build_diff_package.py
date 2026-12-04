#!/usr/bin/env python3
"""公開済みのサイトに、前の版からの差分だけを上げる一式を作る（DB・暗号の鍵・アカウントはそのまま残す）。

    python tools/deploy/build_diff_package.py --base <上げてある版のコミット> [--ref HEAD] [--site report-system]

    app/ がサイトのフォルダーの外にあるサーバー（_boot.php をサーバーに合わせて直してある）では、--app-dir に
    サーバーの app の場所を書く。手順書・差分公開範囲に「app/ の中身はそこに上げる」と書く（一式の中の形は同じ）。
    例: デモ用のサイト（公開側 ~/www/report-system_onion/・app ~/report-system/onion/app）
        python tools/deploy/build_diff_package.py --base <上げてある版> --site report-system_onion --no-ssh --app-dir ~/report-system/onion/app

出力: tools/deploy/output/diff_<日時>_<base>_<ref>/
    <site>/            ← 追加・変更したファイルだけ。この中身を、サーバーの ~/www/<site>/ に上書きで上げる
                         （--app-dir を付けたときは、<site>/app/ の中身だけ、その場所に上げる）
    <site>.zip         ← 上の <site>/ を zip にしたもの
    差分公開範囲.txt   ← 上げるもの・消すもの・触らないもの（サーバーには上げない）
    差分公開範囲_フォルダーごと/<フォルダー>.txt ← 上の一覧を、上げる先のフォルダーごとに分けたもの（FTP でフォルダーごとに上げて確かめるため。
                         直下.txt・admin.txt・app_lib.txt のように、フォルダーの / を _ にした名前。サーバーには上げない）
    反映手順.txt       ← 上げる人に渡す手順（サーバーには上げない）
    お知らせ.txt       ← --notice を付けたときだけ。反映のあとに post_notice.php で全員のホームに出す（www の外に上げる）

入れないもの・確かめることは build_package.py と同じ（docs/・tools/・config.local*.php・DB・鍵は入らない）。
DB の形（app/lib/schema.php）が変わっていれば、手順に migrate.php の実行を入れる。
コミットした内容だけを使う。Python 3.8 以上の標準ライブラリと git だけで動く。
"""
import argparse
import posixpath
import datetime
import io
import os
import re
import subprocess
import sys
import tarfile
import zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(os.path.join(HERE, "..", ".."))

# build_package.py と同じ決まり
FORBIDDEN_SUFFIXES = (".md", ".py", ".pyc", ".sqlite", ".sqlite3", ".key", ".json", ".log", ".bak")
FORBIDDEN_NAMES = ("config.local.php", "config.local.example.php")
# DB の形が変わったかを見るファイル（変わっていれば migrate.php を実行する）
SCHEMA_PATH_LIST = ("app/lib/schema.php", "app/bin/migrate.php")

# 標準のよくある質問（変わっていれば、反映のあとに取り込む手順を入れる）
FAQ_STANDARD_PATH = "app/lib/faq_standard.php"
FAQ_STEP_TEXT = """  □ よくある質問（この版で標準のよくある質問が変わった）:
     a. 開発担当から答えを直す CSV（同じフォルダーの「よくある質問_答えの直し_*.csv」）が届いていれば、先に取り込む。
        メニューの「よくある質問の記録」の「CSV で出す・まとめて直す」で CSV を選び、「確かめる」で変わる内容を見てから反映する。
        画面や CSV で一度直した質問は、次の b で答えが新しくならないため。CSV を出したあとに画面で直した質問は、取り込みで断られる（変わらない）
     b. よくある質問の画面の「すべての質問」の下の「標準のよくある質問を取り込む（まだ載っていない n 件）」を押す。
        足した件数・答えを新しくした件数・質問の文を書き換えた件数が出る。出た数を開発担当に送る
"""
# お知らせの署名（app/lib/notice.php の NOTICE_AI_SIGNATURE と同じ。post_notice.php が本文の最後に付ける）
NOTICE_AI_SIGNATURE = "以上、システム管理補佐（AI）より"

SCOPE_TEXT = """月次報告システム 差分公開範囲（{stamp}）

対象のサイト: ~/www/{site}/
{app_dir_line}今サーバーにある版: {base_commit}（{base_subject}）
上げる版:           {head_commit}（{head_subject}）

■ 上げるもの（追加 {added_count} ・変更 {modified_count} ファイル）
{upload_instruction}
  フォルダーごとの一覧は「差分公開範囲_フォルダーごと」の中にある（{folder_count} フォルダー。{folder_names}）。
{upload_listing}

■ サーバーから消すもの（{deleted_count} ファイル）
{delete_listing}

■ 触らないもの（消さない・上書きしない）
  {app_root}/data/（DB。アカウントと、これまでの報告・回答が入っている）
  {app_root}/keys/（暗号の鍵。消すと「限定」の項目や回答が読めなくなる）
  {app_root}/logs/・{app_root}/backups/・{app_root}/config/config.local.php（あれば）
  サーバーに合わせて直したファイル（{app_root}/config/config.php・_boot.php など。上の一覧に無ければ上書きしない。
  一覧にあるときは、上げる前に開発担当とサーバー側の直しを確かめる）
  上の一覧にないファイル（前の版のまま使う）

■ DB の形の変更
{schema_note}
"""

FOLDER_SCOPE_TEXT = """月次報告システム 差分公開範囲（{stamp}）フォルダー: {folder_label}

上げる先: {folder_destination}
今サーバーにある版: {base_commit} → 上げる版: {head_commit}
このフォルダーで上げる（追加 {added_count}・変更 {modified_count}）・消す（{deleted_count}）ファイル。全体は「差分公開範囲.txt」。

■ 上げるもの（同じ名前の「{site}」フォルダーの {folder_path} から）
{upload_listing}

■ サーバーから消すもの
{delete_listing}
"""

STEPS_TEXT = """月次報告システム 差分の反映手順（{stamp}）

対象: ~/www/{site}/（今の版 {base_commit} → {head_commit}）
{app_dir_line}すでにアカウントを配って使っているサイトなので、DB・暗号の鍵・アカウントは消さずに、差分だけを上げます。
上げるもの・消すものの一覧は「差分公開範囲.txt」にあります。

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
0. やってはいけないこと
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  - ~/www/{site}/ の中身をすべて消すこと（DB と鍵が消え、配ったアカウントが使えなくなります）
  - {app_root}/data・{app_root}/keys・{app_root}/logs・{app_root}/backups を消す・上書きすること
{app_dir_warning}  - seed_template.php・create_user.php を実行すること
  - このファイルと差分公開範囲.txt をサーバーに上げること
  - 一式のフォルダーの中で migrate.php などのコマンドを流すこと（一式に config.php は入っていないので止まる。
    コマンドは、必ず ~/www/{site} に移ってから流す）
  - 「{site}」フォルダーの中から、ファイルを選んで一部だけ上げること（新旧のファイルが混ざると
    「Call to undefined function」で止まる。中身をまるごと上げる）
  - DB を手元の PC に持ってきて移行し、上げ直すこと（その間に入った報告が消える。移行はサーバーの DB で流す）
    （ライトプランで DB のデータを直すときは、DB の保守の画面と道具を使う。システム運用のマニュアル §9.13）
  - メンテナンス中にしないで上げること・控えを取らないで上げること（1 を飛ばさない）

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
1. メンテナンス中にして、DB の控えを取る（必ず行う）
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  □ 管理者でログインし、管理のトップの「メンテナンス」を開始する（終わる日時は余裕を持って長めに）
{backup_step}
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
2. ファイルを上げる
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
{upload_step}{delete_step}
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
3. DB の形を新しくする（{migrate_way}）
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
{migrate_step}
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
4. 確かめる
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  □ https://<サーバー>/{site}/health.php が「ok」
  □ 配ったアカウントでログインでき、これまでの報告・回答が見える
{faq_step}  □ 困ったら: 2 の前に戻すには、1 の控え（{app_root}/backups/）と前の版の一式を開発担当に相談する
  □ 問題がなければ、管理のトップでメンテナンスを終える（記録に maintenance:end が残る）
{notice_step}"""

SSH_BACKUP_TEXT = """  cd ~/www/{site}
  php {app_root}/bin/backup.php
  □ 「バックアップ」の行が出て、エラーが出ないことを確かめる
  □ 管理のトップの「最後のバックアップ」に、今の日時が出ることを確かめる
     （「まだありません」と出ていたら、控えが取れていない。進まずに開発担当に連絡する）
  □ 毎日のバックアップの定期実行（php app/bin/backup.php）が入っていなければ、この機会に入れる
"""

# SSH の無いサーバー（ライトプラン。K-084）: 控えと DB の形は、画面のボタンで行う。DB の保守の画面がまだ無い版では使えない
NO_SSH_BACKUP_TEXT = """  □ https://<サーバー>/{site}/admin/db_maint.php を開き、「サーバーに控えを作る」を押す
     （この画面がまだ無い版から上げるときは、ここは飛ばす。3 の「DB の形を新しくする」が、DB を変える前に
       サーバーに控えを作る。ファイルを上げるだけでは DB は変わらないので、そのときの控えが上げる前の DB と同じになる）
  □ 「サーバーに控えを作りました」と出て、管理のトップの「最後のバックアップ」に今の日時が出ることを確かめる
  □ 保守の鍵を登録してあれば、メンテナンスを始めたときに DB の暗号化した写し（{app_root}/maintenance/X….rkx）もできている。
     FTP で落として、手元に控えとして残す（道具の prune で新しい 3 つまで）
"""

NO_SSH_MIGRATE_TEXT = """  □ https://<サーバー>/{site}/admin/db_maint.php を開く（ホームなどほかの画面は、DB の形を新しくするまでエラーになることがある。
     この画面の URL を直接開く）
  □ パスワードと 2 段階認証のアプリの 6 桁のコードを入れて「DB の形を新しくする」を押す（先にサーバーに控えを作る）
  □ 「DB の形を新しくしました」と、足した列などの行が出ることを確かめる
  □ 出た行を開発担当に送る
"""

NO_SSH_NOTICE_STEP_TEXT = """
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
5. 更新のお知らせを出す（画面。4 で問題がなければ）
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  全員のホームに、この版で変わることのお知らせを出します。文は開発担当が書いたものです（サーバーには上げない）。
  □ 管理の「更新のお知らせ」の画面を開き、同じフォルダーの「お知らせ.txt」の「題名: 」の行を題名に、「---」より下を本文に写す
  □ 出す期間は、お知らせ.txt に書いてあればそのとおりに、無ければ今日から 2 週間にする
  □ 本文の最後に「{signature}」の 1 行を足して、出す
  □ ホームの「更新のお知らせ」に出ていることを確かめる
"""

NOTICE_STEP_TEXT = """
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
5. 更新のお知らせを出す（SSH。4 で問題がなければ）
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  全員のホームに、この版で変わることのお知らせを出します。文は開発担当が書いたもので、最後に「{signature}」と付きます。
  □ 同じフォルダーの「お知らせ.txt」を、サーバーの www の外（例: ~/お知らせ.txt）に上げる（~/www/ の中には置かない）
  cd ~/www/{site}
  php {app_root}/bin/post_notice.php --file=$HOME/お知らせ.txt --dry-run
  □ 題名・出す期間・本文が出て、「確かめだけです」と出ることを確かめる
  php {app_root}/bin/post_notice.php --file=$HOME/お知らせ.txt
  □ 「お知らせを出しました」と出る（もう一度流しても「同じお知らせがあります」となり、二重には出ない）
  □ ホームの「更新のお知らせ」に出ていることを確かめ、~/お知らせ.txt を消す
  □ 直したいときは、管理の「更新のお知らせ」の画面で直す・消す
"""


def git(*args, binary=False):
    output = subprocess.run(["git", "-C", ROOT] + list(args), check=True, stdout=subprocess.PIPE).stdout
    return output if binary else output.decode("utf-8").strip()


def folder_label(folder_path):
    """フォルダーごとの一覧の見出し（直下は「直下」）"""
    return folder_path if folder_path else "直下"


def folder_file_name(folder_path):
    """フォルダーごとの一覧のファイル名（app/lib → app_lib.txt。直下 → 直下.txt）"""
    return (folder_path.replace("/", "_") if folder_path else "直下") + ".txt"


def git_or_empty(*args):
    """git を流し、失敗したら（その版にファイルが無いなど）空の文字列を返す"""
    completed = subprocess.run(["git", "-C", ROOT] + list(args), stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
    return completed.stdout.decode("utf-8", "replace") if completed.returncode == 0 else ""


def package_path(repository_path):
    """リポジトリの場所を、一式の中の場所にする（public/ は直下へ、app/ はそのまま）。入れないものは None"""
    if repository_path.startswith("public/"):
        destination = repository_path[len("public/"):]
    elif repository_path.startswith("app/"):
        destination = repository_path
    else:
        return None
    if os.path.basename(destination) in FORBIDDEN_NAMES or "__pycache__" in destination.split("/"):
        return None
    return destination


def notice_errors(notice_text, ref):
    """お知らせの文が、上げる版の notice_parse_file()（app/lib/notice.php）で読めるか。上限は、その版の定数を読む"""
    notice_library_text = git_or_empty("show", "%s:app/lib/notice.php" % ref)
    title_match = re.search(r"const NOTICE_TITLE_MAX_LENGTH = (\d+);", notice_library_text)
    body_match = re.search(r"const NOTICE_BODY_MAX_LENGTH = (\d+);", notice_library_text)
    title_max_length = int(title_match.group(1)) if title_match else 60
    body_max_length = int(body_match.group(1)) if body_match else 1000
    line_list = notice_text.replace("\r\n", "\n").split("\n")
    separator_index = [line.strip() for line in line_list].index("---")
    error_list, title_text = [], ""
    for header_line in line_list[:separator_index]:
        header_match = re.match(r"^\s*(題名|出す日数)\s*[:：]\s*(.*?)\s*$", header_line)
        if not header_match:
            if header_line.strip():
                error_list.append("読めない行があります（使えるのは「題名: 」「出す日数: 」だけ）: " + header_line)
            continue
        if header_match.group(1) == "題名":
            title_text = header_match.group(2)
        elif not re.match(r"^[0-9]{1,3}$", header_match.group(2)) or not 1 <= int(header_match.group(2)) <= 365:
            error_list.append("出す日数は 1〜365 の数にしてください: " + header_match.group(2))
    body_text = "\n".join(line_list[separator_index + 1:]).strip()
    if not body_text.endswith(NOTICE_AI_SIGNATURE):
        body_text = (body_text + "\n\n" if body_text else "") + NOTICE_AI_SIGNATURE
    if not title_text:
        error_list.append("題名がありません（「題名: 」の行）")
    elif len(title_text) > title_max_length:
        error_list.append("題名は %d 文字以内にしてください（今は %d 文字）" % (title_max_length, len(title_text)))
    if len(body_text) > body_max_length:
        error_list.append("本文は署名を含めて %d 文字以内にしてください（今は %d 文字）" % (body_max_length, len(body_text)))
    return error_list


def build_info_php(ref):
    """上げる版の印（app/build_info.php）。システムの状態の画面（G-28）に「上げてある版」として出す"""
    commit = git("rev-parse", "--short", ref).strip()
    branch = git("rev-parse", "--abbrev-ref", ref).strip() if ref == "HEAD" else ref
    built_at = datetime.datetime.now().strftime("%Y-%m-%d %H:%M")
    return ("<?php\n\n// 一式を作る道具が書いた、上げた版の印（手で直さない。システムの状態の画面に出す）\n"
            "return ['commit' => '%s', 'branch' => '%s', 'built_at' => '%s'];\n" % (commit, branch.replace("'", ""), built_at)).encode("utf-8")


def main():
    argument_parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    argument_parser.add_argument("--base", required=True, help="サーバーに今ある版のコミット")
    argument_parser.add_argument("--ref", default="HEAD", help="上げる版（既定: HEAD）")
    argument_parser.add_argument("--site", default="report-system", help="サーバーのフォルダー名（~/www/<site>/。既定: report-system）")
    argument_parser.add_argument("--no-ssh", action="store_true",
                                 help="SSH の無いサーバー（さくらのライトプラン）向けの手順にする。控えと DB の形は、画面のボタンで行う（K-084）")
    argument_parser.add_argument("--app-dir", help="サーバーの app の場所（サイトのフォルダーの外に置いているとき。例: ~/report-system/onion/app）。"
                                                         "手順書・差分公開範囲に、app/ の中身をそこに上げると書く。無ければ ~/www/<site>/app")
    argument_parser.add_argument("--notice", help="反映のときに出す更新のお知らせの文（app/bin/post_notice.php の形）。一式に「お知らせ.txt」として入れ、手順に 5 を足す")
    arguments = argument_parser.parse_args()
    app_dir = (arguments.app_dir or "").strip().rstrip("/")
    if app_dir and (not app_dir.startswith(("~/", "/")) or " " in app_dir or app_dir in ("~", "/")):
        sys.exit("--app-dir は ~/ か / で始まる、空白の無いサーバーの場所にしてください: %s" % arguments.app_dir)
    site_root = "~/www/%s" % arguments.site
    app_root = app_dir or "app"   # 手順書に書く app の場所（無ければ ~/www/<site> に移ってからの相対）

    def server_folder(folder_path):
        """一式の中のフォルダー（app/lib など）を、サーバーの上げる先にする"""
        if app_dir and (folder_path == "app" or folder_path.startswith("app/")):
            return app_dir + folder_path[len("app"):] + "/"
        return site_root + "/" + ((folder_path + "/") if folder_path else "")

    notice_text = None
    if arguments.notice:
        with open(arguments.notice, encoding="utf-8-sig") as notice_file:
            notice_text = notice_file.read()
        if not any(line.strip() == "---" for line in notice_text.splitlines()):
            sys.exit("お知らせの文に「---」の行がありません（上に「題名: 」、下に本文）: %s" % arguments.notice)
        notice_error_list = notice_errors(notice_text, arguments.ref)
        if notice_error_list:
            sys.exit("お知らせの文が、app/bin/post_notice.php で読めない形です（%s）:\n  %s" % (arguments.notice, "\n  ".join(notice_error_list)))
        # 結びの行は反映の手順（画面）か post_notice.php が付けるので、文の終わりにあれば外す（二重に出さない）
        notice_line_list = notice_text.rstrip().splitlines()
        if notice_line_list and notice_line_list[-1].strip() == NOTICE_AI_SIGNATURE:
            notice_text = "\n".join(notice_line_list[:-1]).rstrip() + "\n"
        if "app/bin/post_notice.php" not in git("ls-tree", "-r", "--name-only", arguments.ref, "--", "app/bin/post_notice.php"):
            sys.exit("上げる版に app/bin/post_notice.php がありません（--notice は使えません）")

    base_commit = git("rev-parse", "--short", arguments.base)
    head_commit = git("rev-parse", "--short", arguments.ref)
    if git("status", "--porcelain", "--", "public", "app") and arguments.ref == "HEAD":
        print("注意: public/ か app/ にコミットしていない変更があります。一式には入りません。")

    status_line_list = git("-c", "core.quotepath=false", "diff", "--name-status", "--no-renames", arguments.base, arguments.ref, "--", "public", "app").splitlines()
    added_path_list, modified_path_list, deleted_path_list = [], [], []
    for status_line in status_line_list:
        status_code, repository_path = status_line.split("\t", 1)
        destination = package_path(repository_path)
        if destination is None:
            continue
        {"A": added_path_list, "M": modified_path_list, "D": deleted_path_list}.get(status_code[0], modified_path_list).append(destination)
    upload_path_list = sorted(added_path_list + modified_path_list)
    if not upload_path_list and not deleted_path_list:
        sys.exit("差分がありません（%s と %s で public/・app/ が同じ）" % (base_commit, head_commit))
    bad_path_list = [path for path in upload_path_list if path.endswith(FORBIDDEN_SUFFIXES)]
    if bad_path_list:
        sys.exit("入れてはいけないものが差分にあります: %s" % bad_path_list)

    # 上げるファイルの中身は、上げる版の内容（改行は git に入っているまま）
    tar_bytes = git("-c", "core.autocrlf=false", "archive", "--format=tar", arguments.ref, "public", "app", binary=True)
    content_by_destination = {}
    with tarfile.open(fileobj=io.BytesIO(tar_bytes)) as tar_file:
        for member in tar_file.getmembers():
            destination = package_path(member.name) if member.isfile() else None
            if destination in upload_path_list:
                content_by_destination[destination] = tar_file.extractfile(member).read()

    content_by_destination["app/build_info.php"] = build_info_php(arguments.ref)
    if "app/build_info.php" not in upload_path_list:
        upload_path_list = sorted(upload_path_list + ["app/build_info.php"])
        # 毎回上書きする。今サーバーにある版が版の印を読む版（system_status.php が build_info.php を読む）なら、その一式が置いているので変更、そうでなければ追加
        base_reads_build_info = "build_info.php" in git_or_empty("show", "%s:app/lib/system_status.php" % arguments.base)
        (modified_path_list if base_reads_build_info else added_path_list).append("app/build_info.php")
    stamp = datetime.datetime.now().strftime("%Y%m%d_%H%M%S")
    output_directory = os.path.join(HERE, "output", "diff_%s_%s_%s" % (stamp, base_commit, head_commit))
    for destination, content in content_by_destination.items():
        file_path = os.path.join(output_directory, arguments.site, *destination.split("/"))
        os.makedirs(os.path.dirname(file_path), exist_ok=True)
        with open(file_path, "wb") as output_file:
            output_file.write(content)
    with zipfile.ZipFile(os.path.join(output_directory, arguments.site + ".zip"), "w", zipfile.ZIP_DEFLATED) as zip_file:
        for destination in upload_path_list:
            zip_file.writestr(arguments.site + "/" + destination, content_by_destination[destination])

    schema_changed = any(path in SCHEMA_PATH_LIST for path in added_path_list + modified_path_list)
    folder_path_list = sorted({posixpath.dirname(path) for path in upload_path_list + deleted_path_list})
    mark_by_path = {path: "追加" for path in added_path_list}
    mark_by_path.update({path: "変更" for path in modified_path_list})
    format_values = {
        "stamp": stamp, "site": arguments.site,
        "base_commit": base_commit, "base_subject": git("log", "-1", "--format=%ad %s", "--date=format:%Y-%m-%d %H:%M", arguments.base),
        "head_commit": head_commit, "head_subject": git("log", "-1", "--format=%ad %s", "--date=format:%Y-%m-%d %H:%M", arguments.ref),
        "added_count": len(added_path_list), "modified_count": len(modified_path_list), "deleted_count": len(deleted_path_list),
        "upload_count": len(upload_path_list),
        "folder_count": len(folder_path_list),
        "folder_names": "・".join(folder_label(folder_path) for folder_path in folder_path_list),
        "upload_listing": "\n".join("  [%s] %s" % (mark_by_path[path], path) for path in upload_path_list),
        "delete_listing": "\n".join("  %s" % path for path in sorted(deleted_path_list)) or "  なし",
        "schema_note": ("  変わっています。上げたあとに必ず migrate.php を 1 回実行する（反映手順.txt の 3）。\n"
                        "  何度実行しても同じ結果になる。実行すると「〜を追加」「〜を作り直した」の行が出る。") if schema_changed else "  変わっていません（migrate.php の実行は要りません）。",
        "delete_step": (("  □ 差分公開範囲.txt の「サーバーから消すもの」を消す（app/ で始まるものは %s/ から、ほかは %s/ から）\n" % (app_dir, site_root)) if app_dir
                        else ("  □ 差分公開範囲.txt の「サーバーから消すもの」を、~/www/%s/ から消す\n" % arguments.site)) if deleted_path_list else "",
        "app_root": app_root,
        "app_dir_line": ("app の場所: %s/（サイトのフォルダーの外。_boot.php をサーバーに合わせて直してある）\n" % app_dir) if app_dir else "",
        "app_dir_warning": ("  - app/ を ~/www/%s/ の中に上げること（このサーバーの app は %s/ にある。サイトの中に置くと、\n"
                            "    使われない古いプログラムが残り、Web から見えるおそれがある）\n" % (arguments.site, app_dir)) if app_dir else "",
        "upload_instruction": (("  同じフォルダーの「{site}」フォルダーの中身のうち、app/ の中身は {app_dir}/ に、ほかは {site_root}/ に上書きで上げる。".format(
                                   site=arguments.site, app_dir=app_dir, site_root=site_root)) if app_dir
                               else "  同じフォルダーの「{site}」フォルダーの中身を、サーバーの ~/www/{site}/ に上書きで上げる。".format(site=arguments.site)),
        "upload_step": (("  □ 「{site}」フォルダーの app/ の中身を、{app_dir}/ に上書きで上げる（{app_count} ファイル）\n"
                         "     （{app_dir}/app/ にならないよう注意。{app_dir}/lib/session.php のようになれば正しい）\n"
                         "  □ 「{site}」フォルダーの app/ のほかを、{site_root}/ に上書きで上げる（{public_count} ファイル）\n"
                         "     （{site}/{site}/ にならないよう注意。{site_root}/surveys/results.php のようになれば正しい。app/ は上げない）\n").format(
                            site=arguments.site, app_dir=app_dir, site_root=site_root,
                            app_count=sum(1 for path in upload_path_list if path.startswith("app/")),
                            public_count=sum(1 for path in upload_path_list if not path.startswith("app/"))) if app_dir
                        else ("  □ 「{site}」フォルダーの中身を、~/www/{site}/ に上書きで上げる（{count} ファイル）\n"
                              "     （{site}/{site}/ にならないよう注意。~/www/{site}/surveys/results.php のようになれば正しい）\n").format(
                            site=arguments.site, count=len(upload_path_list))),
        "backup_step": (NO_SSH_BACKUP_TEXT if arguments.no_ssh else SSH_BACKUP_TEXT).format(site=arguments.site, app_root=app_root),
        "migrate_way": "画面のボタン" if arguments.no_ssh else "SSH",
        "migrate_step": NO_SSH_MIGRATE_TEXT.format(site=arguments.site) if arguments.no_ssh and schema_changed else ("  cd ~/www/%s\n  php " + app_root + "/bin/migrate.php\n  □ エラーが出ず、最後に「テーブルを確認しました」と出ることを確かめる\n"
                         "  □ 出た行（「〜を追加」「〜を作り直した」）を開発担当に送る\n" % arguments.site) if schema_changed else "  今回は要りません。\n",
        "faq_step": FAQ_STEP_TEXT if FAQ_STANDARD_PATH in added_path_list + modified_path_list else "",
        "notice_step": ((NO_SSH_NOTICE_STEP_TEXT if arguments.no_ssh else NOTICE_STEP_TEXT).format(site=arguments.site, signature=NOTICE_AI_SIGNATURE, app_root=app_root)
                        if notice_text is not None else ""),
    }
    if notice_text is not None:
        with open(os.path.join(output_directory, "お知らせ.txt"), "w", encoding="utf-8", newline="\n") as notice_output_file:
            notice_output_file.write(notice_text)
    for file_name, template_text in (("差分公開範囲.txt", SCOPE_TEXT), ("反映手順.txt", STEPS_TEXT)):
        with open(os.path.join(output_directory, file_name), "w", encoding="utf-8", newline="\r\n") as text_file:
            text_file.write(template_text.format(**format_values))
    # フォルダーごとの一覧（上げる先のフォルダーごとに 1 つ。FTP でフォルダーごとに上げて確かめるため）
    folder_scope_directory = os.path.join(output_directory, "差分公開範囲_フォルダーごと")
    os.makedirs(folder_scope_directory, exist_ok=True)
    for folder_path in folder_path_list:
        folder_upload_list = [path for path in upload_path_list if posixpath.dirname(path) == folder_path]
        folder_delete_list = [path for path in sorted(deleted_path_list) if posixpath.dirname(path) == folder_path]
        folder_values = dict(format_values,
                             folder_label=folder_label(folder_path),
                             folder_path=(folder_path + "/") if folder_path else "",
                             folder_destination=server_folder(folder_path),
                             added_count=sum(1 for path in folder_upload_list if mark_by_path[path] == "追加"),
                             modified_count=sum(1 for path in folder_upload_list if mark_by_path[path] == "変更"),
                             deleted_count=len(folder_delete_list),
                             upload_listing="\n".join("  [%s] %s" % (mark_by_path[path], posixpath.basename(path)) for path in folder_upload_list) or "  なし",
                             delete_listing="\n".join("  %s" % posixpath.basename(path) for path in folder_delete_list) or "  なし")
        with open(os.path.join(folder_scope_directory, folder_file_name(folder_path)), "w", encoding="utf-8", newline="\r\n") as folder_file:
            folder_file.write(FOLDER_SCOPE_TEXT.format(**folder_values))

    print("作りました: %s" % output_directory)
    print("  上げる %d ファイル（追加 %d・変更 %d）・消す %d ファイル・migrate.php %s（%s → %s）"
          % (len(upload_path_list), len(added_path_list), len(modified_path_list), len(deleted_path_list),
             "要る" if schema_changed else "要らない", base_commit, head_commit))
    return 0


if __name__ == "__main__":
    sys.exit(main())

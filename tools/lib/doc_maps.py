#!/usr/bin/env python3
"""ファイルマップ（docs/file_map.md）と、Python のコマンドの一覧（docs/python_commands.md）を作る道具。

各ファイルの頭の説明（Python は docstring、PHP は頭の「// ====」の見出し、シェル・バッチは頭のコメント、Markdown は最初の見出し）と、
Python の引数の定義（argparse の add_argument）から作る。手で書かないので、ファイルを足した・説明を変えたら作り直す。

    python tools/lib/doc_maps.py            2 つの md を作り直す
    python tools/lib/doc_maps.py --check    作り直したものと同じか確かめる（違えば終了コード 1）
"""
import argparse
import ast
import os
import re
import subprocess
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
FILE_MAP_PATH = os.path.join(ROOT, "docs", "file_map.md")
COMMANDS_PATH = os.path.join(ROOT, "docs", "python_commands.md")
# 一覧に入れないもの（反映の一式の写し・撮った画像・確かめの出力）
EXCLUDED_PREFIXES = ("tools/deploy/output/", "docs/manual/images/", "tools/test/output")
# 決まった説明（頭に説明を書けないファイル）
FIXED_DESCRIPTIONS = {
    ".gitignore": "Git に入れないファイルの一覧（鍵・DB・設定の上書き・出力など）",
    ".gitattributes": "改行の形などの Git の扱い",
    "public/.htaccess": "公開側の設定（直接開かせないファイル・PHP の設定）",
    "app/.htaccess": "app/ を外から開かせない（Require all denied）",
    "public/css/app.css": "全画面の見た目（テーマ・スマートフォンの配置・メニュー・カード）",
    "public/js/app.js": "画面の動き（自動保存・確認の表示・二重送信の防止・表示の条件・チャット・メニューの折り畳み）",
}
# フォルダーの説明（表の見出しに出す）
FOLDER_DESCRIPTIONS = {
    "": "リポジトリの直下",
    "public": "公開する入口（本番は ~/www/<サイト>/）。中身は app/pages/ を読むだけ",
    "app": "公開しない本体（本番はサイトの app/。.htaccess で外から開かせない）",
    "app/bin": "サーバーで動かすコマンド（移行・バックアップ・予約の反映・取り込み・鍵の入れ替え）",
    "app/config": "設定（config.local.php で環境ごとに上書き。上書きはリポジトリに入れない）",
    "app/lib": "共通の処理（権限・DB・暗号化・画面の部品の組み立て・よくある質問 など）",
    "app/pages": "画面ごとの処理（入力の確かめ・保存・画面に渡す値）",
    "app/views": "画面の HTML（app/pages から render() で使う）",
    "app/templates": "出力する様式（xlsx）の元",
    "docs": "文書（要件・設計・マニュアル・手順・作業の記録）",
    "docs/detailed_design": "詳細設計書（共通編・DB 編・画面ごと G-01〜）",
    "docs/manual": "マニュアルの HTML（docs/*.md から mdview.py で作る）",
    "tools/2fa": "開発・検証のアカウントの 2 段階認証のコードを出す（開発・検証の環境だけ）",
    "tools/deploy": "反映の一式を作る・確かめる道具",
    "tools/lib": "何度も使う道具（文書・マニュアル・検証環境・メッセージの一覧 など）",
    "tools/test": "自動の確かめ（verify_all.py から流す）と、そのテストデータ",
}


def git_files():
    output = subprocess.run(["git", "-C", ROOT, "-c", "core.quotepath=false", "ls-files", "--cached", "--others", "--exclude-standard"], stdout=subprocess.PIPE, check=True).stdout.decode("utf-8")
    return sorted(path for path in output.split("\n") if path and not path.startswith(EXCLUDED_PREFIXES))


def read_text(path):
    with open(os.path.join(ROOT, path), encoding="utf-8", errors="replace") as handle:
        return handle.read()


def first_sentence(text):
    """1 行目だけ。表の 1 マスに収まるよう、句点までにする"""
    line = text.strip().split("\n")[0].strip()
    return line.replace("|", "／")


def python_docstring(path):
    try:
        return ast.get_docstring(ast.parse(read_text(path))) or ""
    except SyntaxError:
        return ""


def php_heading(path):
    """頭の「// ====」で囲んだ見出し、またはファイルの頭のコメント（関数の説明は使わない）"""
    text = read_text(path)
    banner = re.search(r"^// =+\n// (.+)\n", text, re.M)
    if banner and text.index(banner.group(0)) < 400:
        return banner.group(1)
    head = re.sub(r"^<\?php\s*(declare\(strict_types=1\);\s*)?", "", text)
    top_comment = re.match(r"(?://\s*(.+)|/\*\*?\s*\n?\s*\*?\s*([^\n@][^\n]*))", head)
    if top_comment:
        candidate = (top_comment.group(1) or top_comment.group(2) or "").strip().rstrip("*/").strip()
        if candidate and not candidate.startswith("@var"):
            return candidate
    return ""


def script_comment(path):
    """シェル・バッチ・PowerShell の頭のコメント"""
    text = read_text(path)
    synopsis = re.search(r"\.SYNOPSIS\s*\n(.+)", text)
    if synopsis:
        return synopsis.group(1).strip()
    for line in text.split("\n")[:6]:
        stripped = line.strip()
        match = re.match(r"^(?:#|REM|rem|::)\s*(.+)$", stripped)
        if match and not stripped.startswith("#!") and "@echo" not in stripped.lower():
            return match.group(1)
    return ""


def markdown_heading(path):
    for line in read_text(path).split("\n"):
        if line.startswith("# "):
            return line[2:].strip()
    return ""


def entry_target(path):
    """public/ の入口が読む app/pages/ のファイル"""
    match = re.search(r"APP_DIR \. '/(pages/[\w/]+\.php)'", read_text(path))
    return "app/" + match.group(1) if match else ""


def view_users(view_name, page_texts):
    """その画面の部品を render() で使う app/pages/ のファイル"""
    pattern = re.compile(r"render\(\s*'" + re.escape(view_name) + r"'")
    return [path for path, text in page_texts.items() if pattern.search(text)]


def describe(path, page_texts):
    if path in FIXED_DESCRIPTIONS:
        return FIXED_DESCRIPTIONS[path]
    if path.endswith(".py"):
        return first_sentence(python_docstring(path))
    if path.endswith(".md"):
        return markdown_heading(path)
    if path.endswith((".sh", ".bat", ".ps1")):
        return script_comment(path)
    if path.startswith("public/") and path.endswith(".php"):
        target = entry_target(path)
        own = php_heading(path)
        if target:
            target_heading = php_heading(target)
            return "入口 → `%s`%s" % (target, "（" + target_heading + "）" if target_heading else "")
        return own
    if path.startswith("app/views/") and path.endswith(".php"):
        users = view_users(path[len("app/views/"):-len(".php")], page_texts)
        own = php_heading(path)
        if own:
            return own
        if users:
            heading = php_heading(users[0])
            return "画面の HTML（`%s`%s）" % ("`・`".join(users), "。" + heading if heading else "")
        return "画面の部品（layout などから読む）"
    if path.endswith(".php"):
        return php_heading(path)
    if path.startswith("docs/manual/") and path.endswith(".html"):
        return "マニュアルの HTML（`docs/%s.md` から mdview.py で作る）" % os.path.basename(path)[:-len(".html")]
    if path.endswith(".xlsx"):
        return "様式の元（Excel）"
    if path.endswith((".tsv", ".txt", ".csv")):
        first = read_text(path).split("\n")[0].lstrip("#").strip()
        return first
    return ""


def build_file_map():
    files = git_files()
    page_texts = {path: read_text(path) for path in files if path.startswith("app/pages/")}
    folders = {}
    for path in files:
        folder = os.path.dirname(path)
        folders.setdefault(folder, []).append(path)
    lines = ["# ファイルマップ", "",
             "リポジトリの各ファイルが何をするものかの一覧です。`python tools/lib/doc_maps.py` で作り直します（手で直さない）。",
             "説明は、各ファイルの頭の説明（Python の docstring・PHP の頭の見出し・シェルとバッチの頭のコメント・Markdown の最初の見出し）から取ります。",
             "フォルダーの構成の考え方は [共通編 §1](detailed_design/00_common.md) と [システムの構成](system_architecture.md) を見てください。", ""]
    lines += ["## 目次", ""]
    for folder in sorted(folders):
        lines.append("- [%s](#%s)（%d）" % (folder or "（直下）", anchor(folder or "（直下）"), len(folders[folder])))
    lines.append("")
    for folder in sorted(folders):
        lines += ["## %s" % (folder or "（直下）"), ""]
        description = FOLDER_DESCRIPTIONS.get(folder)
        if description:
            lines += [description, ""]
        lines += ["| ファイル | 何をするものか |", "|---|---|"]
        for path in folders[folder]:
            lines.append("| `%s` | %s |" % (os.path.basename(path), describe(path, page_texts) or "（説明なし）"))
        lines.append("")
    return "\n".join(lines)


def anchor(heading):
    """mdview.py と GitHub の見出しのリンクの形（小文字・記号を外す・空白は -）"""
    return re.sub(r"[^\w\- ]", "", heading.lower()).replace(" ", "-")


def argparse_options(tree):
    """add_argument の呼び出しから、引数の名前と help を取り出す"""
    options = []
    for node in ast.walk(tree):
        if isinstance(node, ast.Call) and isinstance(node.func, ast.Attribute) and node.func.attr == "add_argument":
            names = [arg.value for arg in node.args if isinstance(arg, ast.Constant) and isinstance(arg.value, str)]
            help_text = ""
            for keyword in node.keywords:
                if keyword.arg == "help":
                    help_text = constant_text(keyword.value)
            if names:
                options.append((names, help_text))
    options.sort(key=lambda option: option[0][0].startswith("-"))
    return options


def constant_text(node):
    """文字列の定数（"a" "b" のつなぎ・% の書式の左側を含む）"""
    if isinstance(node, ast.Constant) and isinstance(node.value, str):
        return node.value
    if isinstance(node, ast.BinOp):
        return constant_text(node.left)
    if isinstance(node, ast.JoinedStr):
        return "".join(part.value for part in node.values if isinstance(part, ast.Constant))
    return ""


def build_commands():
    files = [path for path in git_files() if path.endswith(".py")]
    groups = {}
    for path in files:
        groups.setdefault(os.path.dirname(path), []).append(path)
    lines = ["# Python のコマンドの一覧", "",
             "リポジトリの Python の道具と、その動かし方の一覧です。`python tools/lib/doc_maps.py` で作り直します（手で直さない）。",
             "説明は各ファイルの頭の説明（docstring）、引数は argparse の定義から取ります。リポジトリの直下で動かします（Windows は `python`、Ubuntu は `python3`）。",
             "", "- 開発の環境（ポート 8000）・検証の環境（ポート 8100）で動かすものと、サーバーの外で動かすものがあります。各コマンドの説明に従ってください。",
             "- 確かめ（tools/test）は、ふつうは `verify_all.py` から流します。1 つだけ流すときは `--only` に工程の名前を付けます。", ""]
    lines += ["## 目次", ""]
    for folder in sorted(groups):
        lines.append("- [%s](#%s)（%d）" % (folder, anchor(folder), len(groups[folder])))
    lines.append("")
    for folder in sorted(groups):
        lines += ["## %s" % folder, ""]
        description = FOLDER_DESCRIPTIONS.get(folder)
        if description:
            lines += [description, ""]
        for path in groups[folder]:
            text = read_text(path)
            tree = ast.parse(text)
            docstring = ast.get_docstring(tree) or ""
            lines += ["### %s" % os.path.basename(path), ""]
            summary = first_sentence(docstring) or "（説明なし）"
            lines += [summary, ""]
            if "__main__" not in text:
                lines += ["部品です（直接は動かさない。ほかの道具が import して使う）。", ""]
                continue
            usage_lines = [line.strip() for line in docstring.split("\n") if re.match(r"^\s*python3? ", line)]
            options = argparse_options(tree)
            lines += ["```text"]
            if usage_lines:
                lines += usage_lines
            else:
                positional = " ".join("<%s>" % names[0] for names, _ in options if not names[0].startswith("-"))
                lines.append(("python %s %s" % (path, positional)).rstrip() + (" [オプション]" if any(names[0].startswith("-") for names, _ in options) else ""))
            lines += ["```", ""]
            if options:
                lines += ["| 引数 | 意味 |", "|---|---|"]
                for names, help_text in options:
                    lines.append("| `%s` | %s |" % ("` `".join(names), help_text.replace("|", "／").replace("\n", " ") or "—"))
                lines.append("")
    return "\n".join(lines)


def main():
    parser = argparse.ArgumentParser(description="ファイルマップと Python のコマンドの一覧を作る")
    parser.add_argument("--check", action="store_true", help="作り直したものと同じか確かめる（違えば終了コード 1）")
    arguments = parser.parse_args()
    outputs = [(FILE_MAP_PATH, build_file_map() + "\n"), (COMMANDS_PATH, build_commands() + "\n")]
    stale = []
    for path, content in outputs:
        current = open(path, encoding="utf-8").read() if os.path.isfile(path) else None
        if arguments.check:
            if current != content:
                stale.append(path)
        elif current != content:
            with open(path, "w", encoding="utf-8", newline="\n") as handle:
                handle.write(content)
            print("作り直した: " + os.path.relpath(path, ROOT))
    if arguments.check:
        for path in stale:
            print("NG  %s が古い（python tools/lib/doc_maps.py で作り直す）" % os.path.relpath(path, ROOT))
        print("OK" if not stale else "NG %d" % len(stale))
        return 1 if stale else 0
    return 0


if __name__ == "__main__":
    sys.exit(main())

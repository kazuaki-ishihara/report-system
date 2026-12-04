#!/usr/bin/env python3
"""mdview: Markdown を HTML にしてブラウザーで見る道具（docs/ の設計書・マニュアルを読むため）。

    python3 tools/lib/mdview.py docs/operation_manual.md          # HTML にしてブラウザーで開く
    python3 tools/lib/mdview.py docs                              # docs/ を一覧から読む（ローカルのサーバー）
    python3 tools/lib/mdview.py docs --port 8765 --no-open        # サーバーだけ起動して URL を出す
    python3 tools/lib/mdview.py docs/basic_design.md -o out.html  # HTML のファイルを書き出すだけ
    python3 tools/lib/mdview.py docs/operation_manual.md -o docs/manual/operation_manual.html   # 操作マニュアルの HTML を作り直す（リポジトリに入れている。画像は隣の images/）
    python3 tools/lib/mdview.py docs/operation_manual.md -o docs/manual/operation_manual.html --check   # 最新かだけを確かめる（自動検証の工程）
    python3 tools/lib/mdview.py docs/operation_manual.md -o 操作マニュアル.html --embed   # 画像をファイルの中に入れる（1 つのファイルで、どこに写しても画像が出る）
    python3 tools/lib/mdview.py docs --mermaid                    # mermaid の図を描く（CDN から読み込む。ネットが要る）
    python3 tools/lib/mdview.py docs --notes ..                   # Git の外のメモ（仮設定.md・未着手.md・手順書の .txt）も一覧に出す

- ファイルを渡すと、HTML を一時フォルダに書いてブラウザーで開く。
- フォルダを渡すか --serve を付けると、127.0.0.1 だけで待ち受けるサーバーを起動する。
  .md へのリンクをたどって読める（止めるときは Ctrl + C）。
- docs/ を渡すと、最初の画面は「文書の一覧」（分類ごと。題名・何の文書か・最終更新・絞り込み）。分類は DOC_CATALOG で決める。
  --notes <フォルダ> を付けると、そのフォルダの .md・.txt（Git の外のメモ）も「Git の外のメモ」として一覧に出し、読める（読むだけ）。
- ブラウザーは Python の webbrowser で開く（Linux は xdg-open・環境変数 BROWSER、Windows・macOS は既定のブラウザー）。
  画面のない端末では --no-open を付け、出た URL・ファイルを別の端末から開く。
- 生の HTML は書き出さない（Markdown の中の <tag> は文字として出す）。

Python 3.8 以上の標準ライブラリだけで動く。Linux・Windows・macOS で同じように使える。
"""
import argparse
import base64
import html
import http.server
import os
import pathlib
import re
import socketserver
import subprocess
import sys
import tempfile
import urllib.parse
import webbrowser

DEFAULT_PORT = 8765
MERMAID_SRC = "https://cdn.jsdelivr.net/npm/mermaid@10.9.1/dist/mermaid.min.js"

# ====================================================================
# インラインの要素
# ====================================================================

_PLACEHOLDER = "\x00{}\x00"
_CODE_SPAN = re.compile(r"(`+)(.+?)\1", re.S)
_IMAGE = re.compile(r'!\[([^\]]*)\]\(\s*([^)\s]+)(?:\s+"([^"]*)")?\s*\)')
_LINK = re.compile(r'\[([^\]]+)\]\(\s*([^)\s]+)(?:\s+"([^"]*)")?\s*\)')
_AUTOLINK = re.compile(r"&lt;((?:https?|mailto):[^&\s]+)&gt;")
_BARE_URL = re.compile(r"(?<![\"'=/\w])(https?://[^\s<>\"'）」]+[^\s<>\"'）」.,、。:;!?])")
_BOLD = re.compile(r"\*\*(?=\S)(.+?)(?<=\S)\*\*|__(?=\S)(.+?)(?<=\S)__")
_ITALIC = re.compile(r"(?<![*\w])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![*\w])")
_STRIKE = re.compile(r"~~(?=\S)(.+?)(?<=\S)~~")
_TAG = re.compile(r"<[^>]+>")
_ALERT = re.compile(r"^\s*\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*$", re.I)
# 囲みの見出しと色（> [!WARNING] のように書く。GitHub と同じ 5 種）
ALERT_LABELS = {
    "NOTE": ("メモ", "callout-note"),
    "TIP": ("ヒント", "callout-tip"),
    "IMPORTANT": ("大切", "callout-important"),
    "WARNING": ("注意", "callout-warning"),
    "CAUTION": ("やってはいけないこと", "callout-caution"),
}


def _safe_url(url, link_rewriter=None):
    """javascript: などは使わせない。.md へのリンクは link_rewriter で書き換える。"""
    url = html.unescape(url)
    scheme = urllib.parse.urlsplit(url).scheme.lower()
    if scheme and scheme not in ("http", "https", "mailto", "file"):
        return "#"
    if link_rewriter is not None:
        url = link_rewriter(url)
    return html.escape(url, quote=True)


def render_inline(text, link_rewriter=None):
    """1 行（または段落）の中の Markdown を HTML にする。"""
    stash = []

    def keep(fragment):
        stash.append(fragment)
        return _PLACEHOLDER.format(len(stash) - 1)

    # コードの中は何も解釈しない
    text = _CODE_SPAN.sub(lambda m: keep("<code>" + html.escape(m.group(2).strip()) + "</code>"), text)
    # \* などの逃がし
    text = re.sub(r"\\([\\`*_{}\[\]()#+\-.!|~<>])", lambda m: keep(html.escape(m.group(1))), text)
    text = html.escape(text, quote=False)

    def image(m):
        alt, src, title = m.group(1), m.group(2), m.group(3)
        title_attr = ' title="{}"'.format(html.escape(title)) if title else ""
        return keep('<img src="{}" alt="{}"{}>'.format(_safe_url(src, link_rewriter), alt, title_attr))

    def link(m):
        label, href, title = m.group(1), m.group(2), m.group(3)
        title_attr = ' title="{}"'.format(html.escape(title)) if title else ""
        return keep('<a href="{}"{}>{}</a>'.format(_safe_url(href, link_rewriter), title_attr, label))

    text = _IMAGE.sub(image, text)
    text = _LINK.sub(link, text)
    text = _AUTOLINK.sub(lambda m: keep('<a href="{0}">{0}</a>'.format(m.group(1))), text)
    text = _BARE_URL.sub(lambda m: keep('<a href="{0}">{0}</a>'.format(m.group(1))), text)
    text = _BOLD.sub(lambda m: "<strong>" + (m.group(1) or m.group(2)) + "</strong>", text)
    text = _ITALIC.sub(r"<em>\1</em>", text)
    text = _STRIKE.sub(r"<del>\1</del>", text)
    # 行末の空白 2 つ・\ は改行
    text = re.sub(r"( {2,}|\\)\n", "<br>\n", text)

    # 入れ子の置き換え（リンクの中のコードなど）を戻す
    for _ in range(3):
        if "\x00" not in text:
            break
        text = re.sub(r"\x00(\d+)\x00", lambda m: stash[int(m.group(1))], text)
    return text


# ====================================================================
# ブロックの要素
# ====================================================================

_FENCE = re.compile(r"^(\s{0,3})(`{3,}|~{3,})\s*([^`\s]*)[^`]*$")
_HEADING = re.compile(r"^\s{0,3}(#{1,6})(?:\s+(.*?))?\s*#*\s*$")
_HR = re.compile(r"^\s{0,3}([-*_])(?:\s*\1){2,}\s*$")
_LIST_ITEM = re.compile(r"^(\s*)([-*+]|\d{1,9}[.)])(\s+|$)(.*)$")
_TABLE_SEP = re.compile(r"^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$")
_QUOTE = re.compile(r"^\s{0,3}>\s?(.*)$")
_TASK = re.compile(r"^\[([ xX])\]\s+(.*)$", re.S)


def _indent_width(line):
    return len(line) - len(line.lstrip(" "))


def _split_table_row(line):
    """表の 1 行をセルに分ける（` ` の中と \\| の | では分けない）。"""
    row = line.strip()
    if row.startswith("|"):
        row = row[1:]
    if row.endswith("|") and not row.endswith("\\|"):
        row = row[:-1]
    cells, current, in_code, i = [], [], False, 0
    while i < len(row):
        ch = row[i]
        if ch == "\\" and i + 1 < len(row) and row[i + 1] == "|":
            current.append("|")
            i += 2
            continue
        if ch == "`":
            in_code = not in_code
        if ch == "|" and not in_code:
            cells.append("".join(current).strip())
            current = []
        else:
            current.append(ch)
        i += 1
    cells.append("".join(current).strip())
    return cells


class Renderer:
    """Markdown の文書 1 つを HTML にする。見出しの一覧（目次用）も集める。"""

    def __init__(self, link_rewriter=None, mermaid=False):
        self.link_rewriter = link_rewriter
        self.mermaid = mermaid
        self.headings = []      # (レベル, id, 文字)
        self._used_ids = {}

    # ---- 見出しの id（GitHub に近い形） ----
    def _heading_id(self, plain):
        slug = re.sub(r"[^\w\- ]", "", plain.strip().lower(), flags=re.UNICODE).replace(" ", "-")
        slug = slug or "section"
        count = self._used_ids.get(slug, 0)
        self._used_ids[slug] = count + 1
        return slug if count == 0 else "{}-{}".format(slug, count)

    def inline(self, text):
        return render_inline(text, self.link_rewriter)

    # ---- ブロックの並び ----
    def render(self, text):
        text = text.replace("\r\n", "\n").replace("\r", "\n").replace("\t", "    ")
        return self.blocks(text.split("\n"))

    def blocks(self, lines, tight=False):
        out = []
        i, n = 0, len(lines)
        while i < n:
            line = lines[i]
            if not line.strip():
                i += 1
                continue

            fence = _FENCE.match(line)
            if fence:
                i = self._code_block(lines, i, fence, out)
                continue

            heading = _HEADING.match(line)
            if heading:
                level = len(heading.group(1))
                content = self.inline(heading.group(2) or "")
                plain = html.unescape(_TAG.sub("", content))
                hid = self._heading_id(plain)
                self.headings.append((level, hid, plain))
                out.append('<h{0} id="{1}"><a class="anchor" href="#{1}" aria-hidden="true">#</a>{2}</h{0}>'.format(
                    level, html.escape(hid, quote=True), content))
                i += 1
                continue

            if _HR.match(line):
                out.append("<hr>")
                i += 1
                continue

            if "|" in line and i + 1 < n and _TABLE_SEP.match(lines[i + 1]) and "-" in lines[i + 1]:
                i = self._table(lines, i, out)
                continue

            if _QUOTE.match(line):
                quoted = []
                while i < n and lines[i].strip() and (_QUOTE.match(lines[i]) or quoted):
                    m = _QUOTE.match(lines[i])
                    quoted.append(m.group(1) if m else lines[i])
                    i += 1
                alert = _ALERT.match(quoted[0]) if quoted else None
                if alert:
                    # 囲み（> [!WARNING] など。GitHub と同じ書き方）: 読む人が見落とさないよう、色と見出しで目立たせる
                    kind = alert.group(1).upper()
                    label, css_class = ALERT_LABELS[kind]
                    out.append('<div class="callout {}" role="note"><p class="callout-title">{}</p>\n{}\n</div>'.format(
                        css_class, html.escape(label), self.blocks(quoted[1:])))
                    continue
                out.append("<blockquote>\n" + self.blocks(quoted) + "\n</blockquote>")
                continue

            if _LIST_ITEM.match(line) and not _HR.match(line):
                i = self._list(lines, i, out)
                continue

            # 段落: 空行か、ほかのブロックの始まりまで
            def keep_break(text):          # 行末の空白 2 つ（改行）は残す
                return text.strip() + ("  " if text.endswith("  ") else "")

            para = [keep_break(line)]
            i += 1
            while i < n and lines[i].strip():
                nxt = lines[i]
                if (_FENCE.match(nxt) or _HEADING.match(nxt) or _HR.match(nxt) or _QUOTE.match(nxt)
                        or _LIST_ITEM.match(nxt)
                        or ("|" in nxt and i + 1 < n and _TABLE_SEP.match(lines[i + 1]) and "-" in lines[i + 1])):
                    break
                para.append(keep_break(nxt))
                i += 1
            body = self.inline("\n".join(para))
            single_image = _IMAGE.fullmatch("\n".join(para).strip())
            if single_image and not tight and single_image.group(1).strip():
                # 画面の画像: 赤い枠の番号の説明（alt）を画像の下に出す（画像と文を見比べやすくする）
                out.append('<figure class="shot">' + body + "<figcaption>" + html.escape(html.unescape(single_image.group(1))) + "</figcaption></figure>")
                continue
            out.append(body if tight else "<p>" + body + "</p>")
        return "\n".join(out)

    def _code_block(self, lines, i, fence, out):
        indent, marker, lang = len(fence.group(1)), fence.group(2), fence.group(3).lower()
        body = []
        i += 1
        while i < len(lines):
            stripped = lines[i].strip()
            if stripped.startswith(marker[0] * len(marker)) and set(stripped) <= {marker[0]}:
                i += 1
                break
            line = lines[i]
            body.append(line[min(indent, _indent_width(line)):])
            i += 1
        code = html.escape("\n".join(body))
        if lang == "mermaid" and self.mermaid:
            out.append('<pre class="mermaid">' + code + "</pre>")
        else:
            cls = ' class="language-{}"'.format(html.escape(lang, quote=True)) if lang else ""
            label = '<span class="lang">{}</span>'.format(html.escape(lang)) if lang else ""
            out.append("<pre>{}<code{}>{}</code></pre>".format(label, cls, code))
        return i

    def _table(self, lines, i, out):
        header = _split_table_row(lines[i])
        aligns = []
        for spec in _split_table_row(lines[i + 1]):
            left, right = spec.startswith(":"), spec.endswith(":")
            aligns.append("center" if left and right else "right" if right else "left" if left else "")
        i += 2
        rows = []
        while i < len(lines) and lines[i].strip() and "|" in lines[i]:
            rows.append(_split_table_row(lines[i]))
            i += 1

        def cell(tag, value, col):
            align = aligns[col] if col < len(aligns) else ""
            style = ' style="text-align:{}"'.format(align) if align else ""
            return "<{0}{1}>{2}</{0}>".format(tag, style, self.inline(value))

        parts = ['<div class="table-wrap"><table>', "<thead><tr>"]
        parts += [cell("th", v, c) for c, v in enumerate(header)]
        parts.append("</tr></thead><tbody>")
        for row in rows:
            row = (row + [""] * len(header))[:len(header)]
            parts.append("<tr>" + "".join(cell("td", v, c) for c, v in enumerate(row)) + "</tr>")
        parts.append("</tbody></table></div>")
        out.append("".join(parts))
        return i

    def _list(self, lines, i, out):
        first = _LIST_ITEM.match(lines[i])
        base_indent = len(first.group(1))
        ordered = first.group(2)[0].isdigit()
        start = int(first.group(2)[:-1]) if ordered else 1
        items, loose = [], False
        n = len(lines)
        while i < n:
            m = _LIST_ITEM.match(lines[i])
            if not m or len(m.group(1)) != base_indent or m.group(2)[0].isdigit() != ordered or _HR.match(lines[i]):
                break
            content_col = len(m.group(1)) + len(m.group(2)) + max(1, min(len(m.group(3)), 4))
            item_lines = [m.group(4)]
            i += 1
            while i < n:
                line = lines[i]
                if not line.strip():
                    # 空行のあと、字下げが続けば同じ項目（ゆるいリスト）
                    j = i + 1
                    while j < n and not lines[j].strip():
                        j += 1
                    if j < n and _indent_width(lines[j]) >= content_col:
                        loose = True
                        item_lines.extend([""] * (j - i))
                        i = j
                        continue
                    if j < n:
                        nm = _LIST_ITEM.match(lines[j])
                        if nm and len(nm.group(1)) == base_indent and nm.group(2)[0].isdigit() == ordered:
                            loose = True
                    break
                if _indent_width(line) >= content_col:
                    item_lines.append(line[content_col:])
                elif _LIST_ITEM.match(line):
                    sub = _LIST_ITEM.match(line)
                    if len(sub.group(1)) <= base_indent:
                        break
                    item_lines.append(line[min(_indent_width(line), content_col):])
                elif _HEADING.match(line) or _FENCE.match(line) or _HR.match(line):
                    break
                else:
                    item_lines.append(line.strip())    # 続きの行（字下げなし）
                i += 1
            items.append(item_lines)

        tag = "ol" if ordered else "ul"
        attrs = ' start="{}"'.format(start) if ordered and start != 1 else ""
        html_items = []
        task_list = False
        for item_lines in items:
            checkbox = ""
            task = _TASK.match(item_lines[0]) if item_lines else None
            if task:
                task_list = True
                checked = " checked" if task.group(1) in "xX" else ""
                checkbox = '<input type="checkbox" disabled{}> '.format(checked)
                item_lines = [task.group(2)] + item_lines[1:]
            body = self.blocks(item_lines, tight=not loose)
            cls = ' class="task"' if task else ""
            html_items.append("<li{}>{}{}</li>".format(cls, checkbox, body))
        cls = ' class="task-list"' if task_list else ""
        out.append("<{0}{1}{2}>\n{3}\n</{0}>".format(tag, attrs, cls, "\n".join(html_items)))
        return i


# ====================================================================
# ページ
# ====================================================================

CSS = """
:root{--bg:#ffffff;--fg:#1f2328;--muted:#59636e;--border:#d1d9e0;--code-bg:#f6f8fa;--link:#0969da;
--th-bg:#f6f8fa;--row-alt:#fafbfc;--side-bg:#f6f8fa;--mark:#0969da;--mark-bg:#ddf4ff;--strong-bg:#fff3a3}
@media (prefers-color-scheme: dark){:root{--bg:#0d1117;--fg:#e6edf3;--muted:#9198a1;--border:#3d444d;
--code-bg:#151b23;--link:#4493f8;--th-bg:#151b23;--row-alt:#10151c;--side-bg:#010409;--mark:#4493f8;--mark-bg:#0c2d6b;--strong-bg:#5c4a00}}
*{box-sizing:border-box}
html{scroll-padding-top:16px}
body{margin:0;background:var(--bg);color:var(--fg);line-height:1.8;
font-family:"BIZ UDGothic","BIZ UDゴシック","Noto Sans JP","Noto Sans CJK JP","Hiragino Sans",Meiryo,sans-serif;font-size:16px;
word-break:auto-phrase;line-break:strict;overflow-wrap:break-word}
.layout{display:flex;align-items:flex-start;min-height:100vh}
nav.toc{position:sticky;top:0;flex:0 0 280px;max-height:100vh;overflow-y:auto;padding:20px 16px;
background:var(--side-bg);border-right:1px solid var(--border);font-size:14px;line-height:1.5}
nav.toc .doc-title{font-weight:700;margin:0 0 4px}
nav.toc .crumb{font-size:12px;color:var(--muted);margin:0 0 12px;word-break:break-all}
nav.toc .crumb a{color:var(--muted)}
nav.toc ul{list-style:none;margin:0;padding:0}
nav.toc li{margin:2px 0}
nav.toc li.l3{padding-left:14px;font-size:13px}
nav.toc a{color:var(--fg);text-decoration:none;display:block;padding:3px 8px;border-radius:4px;border-left:3px solid transparent}
nav.toc a:hover{background:var(--border)}
nav.toc a.current{background:var(--mark-bg);border-left-color:var(--mark);font-weight:700}
nav.toc input{width:100%;padding:6px 8px;margin:0 0 10px;border:1px solid var(--border);border-radius:6px;
background:var(--bg);color:var(--fg);font:inherit}
main{flex:1 1 auto;min-width:0;max-width:980px;padding:32px 40px 80px}
h1,h2,h3,h4,h5,h6{line-height:1.35;margin:1.6em 0 .6em;position:relative}
h1{font-size:2em;border-bottom:1px solid var(--border);padding-bottom:.3em;margin-top:0}
h2{font-size:1.5em;border-bottom:2px solid var(--mark);padding-bottom:.3em;margin-top:2.2em}
h3{font-size:1.25em;border-left:5px solid var(--mark);padding-left:.5em}
strong{background:linear-gradient(transparent 62%,var(--strong-bg) 62%);font-weight:700}
th strong,nav strong{background:none}
main ol{counter-reset:step;list-style:none;padding-left:2.4em}
main ol>li{counter-increment:step;position:relative;margin:.45em 0}
main ol>li::before{content:counter(step);position:absolute;left:-2.2em;top:.2em;width:1.6em;height:1.6em;border-radius:50%;
background:var(--mark);color:#fff;font-size:.85em;font-weight:700;line-height:1.6em;text-align:center}
main ol ol>li::before{background:var(--muted)}
.callout{border:1px solid var(--callout-line);border-left-width:6px;border-radius:6px;padding:.7em 1em .2em;margin:0 0 1.2em;background:var(--callout-bg)}
.callout-title{font-weight:700;margin:0 0 .4em;color:var(--callout-line)}
.callout-title::before{margin-right:.4em}
.callout-note{--callout-line:#0969da;--callout-bg:#ddf4ff}.callout-note .callout-title::before{content:"ℹ"}
.callout-tip{--callout-line:#1a7f37;--callout-bg:#dafbe1}.callout-tip .callout-title::before{content:"✔"}
.callout-important{--callout-line:#8250df;--callout-bg:#fbefff}.callout-important .callout-title::before{content:"★"}
.callout-warning{--callout-line:#9a6700;--callout-bg:#fff8c5}.callout-warning .callout-title::before{content:"⚠"}
.callout-caution{--callout-line:#cf222e;--callout-bg:#ffebe9}.callout-caution .callout-title::before{content:"⛔"}
figure.shot{margin:0 0 1.4em}
figure.shot img{display:block}
figure.shot figcaption{font-size:.92em;color:var(--muted);margin-top:.4em;padding-left:.2em}
.to-top{position:fixed;right:20px;bottom:20px;padding:10px 14px;border-radius:24px;background:var(--mark);color:#fff;
text-decoration:none;font-size:14px;box-shadow:0 2px 6px rgba(0,0,0,.25);opacity:.9}
.to-top:hover{opacity:1}
@media (prefers-color-scheme: dark){.callout{background:transparent}}
.anchor{position:absolute;left:-1em;color:var(--muted);text-decoration:none;opacity:0;font-weight:400}
h1:hover .anchor,h2:hover .anchor,h3:hover .anchor,h4:hover .anchor{opacity:1}
a{color:var(--link)}
p,ul,ol,blockquote,pre,.table-wrap{margin:0 0 1em}
ul,ol{padding-left:2em}
li>ul,li>ol{margin:.25em 0}
li>p{margin:.4em 0}
ul.task-list{list-style:none;padding-left:1.2em}
code{font-family:ui-monospace,Consolas,monospace;font-size:.88em;word-break:normal;overflow-wrap:anywhere;
background:var(--code-bg);padding:.15em .4em;border-radius:5px}
pre{background:var(--code-bg);border:1px solid var(--border);border-radius:6px;padding:14px 16px;overflow:auto;
line-height:1.45;position:relative}
pre code{background:none;padding:0;font-size:.86em;white-space:pre}
pre .lang{position:absolute;top:4px;right:8px;font-size:11px;color:var(--muted)}
pre.mermaid{background:var(--bg);text-align:center}
blockquote{border-left:4px solid var(--border);color:var(--muted);padding:0 1em;margin-left:0}
hr{border:0;border-top:1px solid var(--border);margin:2em 0}
.table-wrap{overflow-x:auto}
table{border-collapse:collapse;font-size:.95em}
th,td{border:1px solid var(--border);padding:6px 12px;vertical-align:top}
th{background:var(--th-bg);text-align:left}
tbody tr:nth-child(2n){background:var(--row-alt)}
img{max-width:100%}
main img{border:1px solid var(--border);border-radius:4px}
.listing li{margin:4px 0}
.listing .dir>a{font-weight:700}
@media (max-width: 900px){.layout{display:block}nav.toc{position:static;max-height:none;border-right:0;
border-bottom:1px solid var(--border)}main{padding:20px 16px 60px}.anchor{display:none}}
@media print{nav.toc,.to-top{display:none}main{max-width:none;padding:0}.anchor{display:none}
.callout,figure.shot{break-inside:avoid}
pre,table,h2,h3{break-inside:avoid}a{color:inherit}}
"""

TOC_FILTER_JS = """
(function(){var box=document.getElementById('toc-filter');if(!box)return;
box.addEventListener('input',function(){var q=box.value.toLowerCase();
document.querySelectorAll('nav.toc li').forEach(function(li){
li.style.display=li.textContent.toLowerCase().indexOf(q)>=0?'':'none';});});})();
(function(){var links=[].slice.call(document.querySelectorAll('nav.toc a[href^="#"]'));if(!links.length||!window.IntersectionObserver)return;
var byId={};links.forEach(function(a){byId[decodeURIComponent(a.getAttribute('href').slice(1))]=a;});
var observer=new IntersectionObserver(function(entries){entries.forEach(function(entry){if(!entry.isIntersecting)return;var a=byId[entry.target.id];if(!a)return;
links.forEach(function(l){l.classList.remove('current');});a.classList.add('current');
var nav=a.closest('nav');if(nav){var r=a.getBoundingClientRect(),n=nav.getBoundingClientRect();if(r.top<n.top||r.bottom>n.bottom){a.scrollIntoView({block:'nearest'});}}});},
{rootMargin:'0px 0px -70% 0px'});
Object.keys(byId).forEach(function(id){var h=document.getElementById(id);if(h)observer.observe(h);});})();
"""


def build_page(title, body_html, headings, crumb_html="", mermaid=False, base_href=None):
    toc_items = []
    for level, hid, text in headings:
        if level in (2, 3):
            toc_items.append('<li class="l{}"><a href="#{}">{}</a></li>'.format(
                level, html.escape(hid, quote=True), html.escape(text)))
    toc = ""
    if toc_items or crumb_html:
        toc = ('<nav class="toc"><p class="doc-title">{}</p>{}'.format(html.escape(title), crumb_html)
               + ('<input id="toc-filter" type="search" placeholder="目次を絞り込む">' if len(toc_items) > 8 else "")
               + "<ul>" + "".join(toc_items) + "</ul></nav>")
    base = '<base href="{}">'.format(html.escape(base_href, quote=True)) if base_href else ""
    mermaid_js = ""
    if mermaid:
        mermaid_js = ('<script src="{}"></script><script>mermaid.initialize({{startOnLoad:true,'
                      'theme:window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"default"}});'
                      "</script>").format(MERMAID_SRC)
    return """<!doctype html>
<html lang="ja"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
{base}<title>{title}</title><style>{css}</style></head>
<body id="top"><div class="layout">{toc}<main>{body}</main></div><a class="to-top" href="#top">▲ 先頭へ</a>
<script>{js}</script>{mermaid}</body></html>
""".format(base=base, title=html.escape(title), css=CSS, toc=toc, body=body_html, js=TOC_FILTER_JS, mermaid=mermaid_js)


def read_markdown(path):
    with open(path, "r", encoding="utf-8-sig", errors="replace") as f:
        return f.read()


def render_file(path, link_rewriter=None, mermaid=False, crumb_html="", base_href=None):
    renderer = Renderer(link_rewriter=link_rewriter, mermaid=mermaid)
    body = renderer.render(read_markdown(path))
    title = next((text for level, _, text in renderer.headings if level == 1), os.path.basename(path))
    return build_page(title, body, renderer.headings, crumb_html, mermaid, base_href)


# ====================================================================
# 1 つのファイルを開く
# ====================================================================

IMAGE_MIME_TYPES = {".png": "image/png", ".jpg": "image/jpeg", ".jpeg": "image/jpeg", ".gif": "image/gif", ".svg": "image/svg+xml", ".webp": "image/webp"}


def embed_images(page, base_directory):
    """<img src="（相対の場所）"> の画像を読み、data: の URL にしてページの中に入れる。見つからない画像の一覧も返す"""
    missing_list = []

    def replace(match):
        source = html.unescape(match.group(2))
        if re.match(r"^[a-zA-Z][a-zA-Z0-9+.-]*:", source) or source.startswith("/"):
            return match.group(0)   # http:・data: など、外の場所はそのまま
        image_path = os.path.normpath(os.path.join(base_directory, urllib.parse.unquote(source)))
        mime_type = IMAGE_MIME_TYPES.get(os.path.splitext(image_path)[1].lower())
        if mime_type is None or not os.path.isfile(image_path):
            missing_list.append(source)
            return match.group(0)
        with open(image_path, "rb") as image_file:
            encoded = base64.b64encode(image_file.read()).decode("ascii")
        return match.group(1) + "data:" + mime_type + ";base64," + encoded + match.group(3)

    return re.sub(r'(<img\b[^>]*?\bsrc=")([^"]*)(")', replace, page), missing_list


def relocate_links(page, markdown_directory, output_directory):
    """書き出した HTML を別のフォルダーに置くとき: 相対の src・href を、書き出した場所から見た相対の場所に直し、
    端末の場所を書いた <base> を消す（リポジトリに置いても、ほかの端末で開いても、画像とリンクが切れない）"""
    def replace(match):
        value = html.unescape(match.group(2))
        if not value or value.startswith(("#", "/")) or re.match(r"^[a-zA-Z][a-zA-Z0-9+.-]*:", value):
            return match.group(0)
        target_part, _sep, fragment = value.partition("#")
        new_value = os.path.relpath(os.path.join(markdown_directory, urllib.parse.unquote(target_part)), output_directory).replace(os.sep, "/")
        new_value = urllib.parse.quote(new_value) + ("#" + fragment if fragment else "")
        return match.group(1) + html.escape(new_value, quote=True) + match.group(3)

    page = re.sub(r'<base href="[^"]*">\n?', "", page)
    return re.sub(r'(<(?:img|a)\b[^>]*?\b(?:src|href)=")([^"]*)(")', replace, page)


def open_file(path, output=None, open_browser=True, mermaid=False, embed=False, check=False):
    path = os.path.abspath(path)
    base_href = pathlib.Path(os.path.dirname(path)).as_uri() + "/"
    page = render_file(path, mermaid=mermaid, base_href=base_href)
    if embed:
        page, missing_list = embed_images(page, os.path.dirname(path))
        for source in missing_list:
            print("画像が見つかりません: {}".format(source), file=sys.stderr)
    elif output:
        page = relocate_links(page, os.path.dirname(path), os.path.dirname(os.path.abspath(output)))
    if output and check:
        # 書き出さずに、今のファイルが作り直したものと同じかだけを確かめる（自動検証の工程「操作マニュアルの HTML が最新」）
        out_path = os.path.abspath(output)
        current = open(out_path, encoding="utf-8").read() if os.path.isfile(out_path) else None
        label = "{} が {} から作り直したものと同じ".format(os.path.relpath(out_path), os.path.relpath(path))
        if current == page:
            print("OK  [共通] " + label)
            return 0
        print("NG  [共通] " + label + "  （python3 tools/lib/mdview.py {} -o {} で作り直す）".format(os.path.relpath(path), os.path.relpath(out_path)))
        return 1
    if output:
        out_path = os.path.abspath(output)
    else:
        out_dir = os.path.join(tempfile.gettempdir(), "mdview")
        os.makedirs(out_dir, exist_ok=True)
        out_path = os.path.join(out_dir, os.path.splitext(os.path.basename(path))[0] + ".html")
    with open(out_path, "w", encoding="utf-8", newline="\n") as f:
        f.write(page)
    print("HTML: {}".format(out_path))
    if open_browser and not output:
        _open_in_browser(pathlib.Path(out_path).as_uri())


def _open_in_browser(url):
    try:
        opened = webbrowser.open(url)
    except Exception:          # noqa: BLE001 ブラウザーがない端末でも止めない
        opened = False
    if not opened:
        print("ブラウザーを開けませんでした。次を開いてください: {}".format(url))


# ====================================================================
# フォルダを読む（ローカルのサーバー）
# ====================================================================

class _Handler(http.server.SimpleHTTPRequestHandler):
    root = "."
    mermaid = False
    notes_root = None   # --notes のフォルダ（Git の外のメモ）。/_notes/ で読む

    def log_message(self, fmt, *args):      # 静かにする（エラーだけ出す）
        if args and str(args[1]).startswith(("4", "5")):
            sys.stderr.write("{} {}\n".format(self.address_string(), fmt % args))

    def _resolve(self):
        rel = urllib.parse.unquote(urllib.parse.urlsplit(self.path).path).lstrip("/")
        target = os.path.realpath(os.path.join(self.root, rel))
        root = os.path.realpath(self.root)
        if target != root and not target.startswith(root + os.sep):
            return None, rel
        return target, rel

    def do_GET(self):
        request_path = urllib.parse.unquote(urllib.parse.urlsplit(self.path).path)
        if request_path.startswith("/_notes/") and self.notes_root:
            self._send_note(request_path[len("/_notes/"):])
            return
        if request_path == "/" and _is_docs_root(self.root):
            self._send_html(build_catalog(self.root, self.notes_root))
            return
        target, rel = self._resolve()
        if target is None or not os.path.exists(target):
            self.send_error(404, "Not Found")
            return
        if os.path.isdir(target):
            if not self.path.split("?")[0].endswith("/"):
                self.send_response(301)
                self.send_header("Location", self.path.split("?")[0] + "/")
                self.end_headers()
                return
            self._send_html(self._listing(target, rel))
            return
        if target.lower().endswith((".md", ".markdown")):
            crumb = self._crumb(rel)
            self._send_html(render_file(target, mermaid=self.mermaid, crumb_html=crumb))
            return
        super().do_GET()

    def translate_path(self, path):         # 静的なファイル（画像など）も root の中だけ
        target, _ = self._resolve()
        return target or os.path.join(self.root, "__not_found__")

    def _send_html(self, page):
        data = page.encode("utf-8")
        self.send_response(200)
        self.send_header("Content-Type", "text/html; charset=utf-8")
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(data)

    def _send_note(self, name):
        """Git の外のメモを読む（--notes のフォルダの直下の .md・.txt だけ）"""
        if not name or "/" in name or "\\" in name or not name.lower().endswith((".md", ".txt")):
            self.send_error(404, "Not Found")
            return
        note_path = os.path.join(self.notes_root, name)
        if not os.path.isfile(note_path):
            self.send_error(404, "Not Found")
            return
        crumb = '<p class="crumb"><a href="/">文書の一覧</a> / Git の外のメモ</p>'
        if name.lower().endswith(".md"):
            self._send_html(render_file(note_path, mermaid=self.mermaid, crumb_html=crumb))
            return
        note_text = _read_text(note_path)
        self._send_html(build_page(name, "<h1>{}</h1><pre class=\"note-text\">{}</pre>".format(html.escape(name), html.escape(note_text)), [], crumb))

    def _crumb(self, rel):
        parts = [p for p in rel.replace("\\", "/").split("/") if p]
        links = ['<a href="/">{}</a>'.format(html.escape(os.path.basename(os.path.realpath(self.root)) or "/"))]
        for idx in range(len(parts) - 1):
            href = "/" + "/".join(urllib.parse.quote(p) for p in parts[:idx + 1]) + "/"
            links.append('<a href="{}">{}</a>'.format(href, html.escape(parts[idx])))
        return '<p class="crumb">{}</p>'.format(" / ".join(links))

    def _listing(self, directory, rel):
        entries = sorted(os.listdir(directory), key=lambda s: s.lower())
        dirs = [e for e in entries if os.path.isdir(os.path.join(directory, e)) and not e.startswith(".")]
        docs = [e for e in entries if e.lower().endswith((".md", ".markdown"))]
        items = []
        if rel.strip("/"):
            items.append('<li class="dir"><a href="../">../</a></li>')
        for d in dirs:
            items.append('<li class="dir"><a href="{}/">{}/</a></li>'.format(urllib.parse.quote(d), html.escape(d)))
        for doc in docs:
            title = _first_heading(os.path.join(directory, doc))
            label = html.escape(doc) + (" — " + html.escape(title) if title else "")
            items.append('<li><a href="{}">{}</a></li>'.format(urllib.parse.quote(doc), label))
        name = "/" + rel.strip("/") if rel.strip("/") else os.path.basename(os.path.realpath(self.root))
        body = "<h1>{}</h1><ul class=\"listing\">{}</ul>".format(html.escape(name), "".join(items) or "<li>Markdown がありません</li>")
        readme = next((d for d in docs if d.lower() == "readme.md"), None)
        if readme:
            renderer = Renderer()
            body += "<hr>" + renderer.render(read_markdown(os.path.join(directory, readme)))
        return build_page(name, body, [], self._crumb(rel + "/x"))


# ====================================================================
# 文書の一覧（docs/ を開いたときの最初の画面）
# ====================================================================

# 分類（表示の順）と、その分類に入る文書（docs/ からの場所。末尾が / なら、そのフォルダの .md すべて）と、何の文書か
DOC_CATALOG = [
    ("要件・全体の設計", [
        ("requirements.md", "要件定義書。要件の分類ごとの番号と、実装の状況（○ onion にある・△ dev8_3 にある・× まだ）"),
        ("basic_design.md", "基本設計書。機能の一覧・画面の一覧・組織と利用の範囲・暗号化・保管期限"),
        ("system_architecture.md", "システムの構成。サーバーの配置・PHP・DB・鍵・バックアップ・反映のしかた"),
        ("redesign_plan.md", "見直しの計画（記録。今の実装と違ってよい）"),
        ("file_map.md", "ファイルマップ。リポジトリの各ファイルが何をするものか（tools/lib/doc_maps.py で作る）"),
        ("python_commands.md", "Python のコマンドの一覧。道具ごとの動かし方と引数（tools/lib/doc_maps.py で作る）"),
    ]),
    ("詳細設計", [
        ("detailed_design/README.md", "詳細設計書の目次"),
        ("detailed_design/00_common.md", "共通編（ファイルの構成・共通の処理・暗号化・権限・困った書き込み §16）"),
        ("detailed_design/01_database.md", "DB 編（表・列・暗号化する列・保管期限）"),
        ("detailed_design/", "画面ごとの詳細設計（G-01〜）"),
    ]),
    ("マニュアル（利用者向け）", [
        ("operation_manual.md", "操作マニュアル（全員）。HTML は manual/operation_manual.html"),
        ("manager_manual.md", "課長・課長代理・主任向けマニュアル。HTML は manual/manager_manual.html"),
        ("admin_manual.md", "システム運用のマニュアル（システム管理者・補佐）。HTML は manual/admin_manual.html"),
    ]),
    ("運用の手順", [
        ("org_revision.md", "組織の改訂の手順（毎年・年の途中で役職者が辞めたとき）"),
        ("project_ledger.md", "案件台帳（客先名・案件名とコードの対応）の使い方"),
    ]),
    ("検証", [
        ("verification_items.md", "検証の項目の一覧（全工程を流したときの、画面ごとの数）"),
    ]),
    ("作業の記録", [
        ("work_resume.md", "作業再開ポイント（守るルール・今の状況・次の作業。再開のときに最初に読む）"),
    ]),
]


def _is_docs_root(root):
    """docs/ のフォルダか（一覧の画面を出すか）"""
    return os.path.isfile(os.path.join(root, "requirements.md")) or os.path.isfile(os.path.join(root, "basic_design.md"))


def _read_text(path):
    with open(path, "rb") as handle:
        raw = handle.read()
    for encoding in ("utf-8-sig", "cp932"):
        try:
            return raw.decode(encoding)
        except UnicodeDecodeError:
            continue
    return raw.decode("utf-8", "replace")


def _git_dates(root):
    """文書ごとの最後のコミットの日（git が無い・リポジトリでなければ空）"""
    try:
        output = subprocess.run(["git", "-C", root, "-c", "core.quotepath=false", "log", "--format=@%ad", "--date=short", "--name-only", "--", "."],
                                stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, timeout=20).stdout.decode("utf-8", "replace")
        prefix = subprocess.run(["git", "-C", root, "rev-parse", "--show-prefix"], stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                                timeout=10).stdout.decode("utf-8", "replace").strip()
    except (OSError, subprocess.SubprocessError):
        return {}
    date_by_path = {}
    current_date = ""
    for line in output.splitlines():
        if line.startswith("@"):
            current_date = line[1:]
        elif line.strip():
            relative = line.strip()[len(prefix):] if prefix and line.strip().startswith(prefix) else line.strip()
            date_by_path.setdefault(relative, current_date)
    return date_by_path


def _git_changed(root):
    """コミットしていない変更がある文書（docs/ からの場所）。git が無ければ空"""
    try:
        output = subprocess.run(["git", "-C", root, "-c", "core.quotepath=false", "status", "--porcelain", "--relative", "--", "."],
                                stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, timeout=20).stdout.decode("utf-8", "replace")
    except (OSError, subprocess.SubprocessError):
        return set()
    return {line[3:].strip().strip('"') for line in output.splitlines() if len(line) > 3}


def _catalog_row(root, relative, description, date_by_path, changed=frozenset()):
    full_path = os.path.join(root, *relative.split("/"))
    title = _first_heading(full_path) or os.path.basename(relative)
    href = "/" + "/".join(urllib.parse.quote(part) for part in relative.split("/"))
    committed = date_by_path.get(relative, "")
    modified = ""
    try:
        import datetime as _datetime
        modified = _datetime.datetime.fromtimestamp(os.path.getmtime(full_path)).strftime("%Y-%m-%d")
    except OSError:
        pass
    pending = " <span class=\"doc-tag\">コミット前の変更</span>" if relative in changed else ("" if committed else " <span class=\"doc-tag\">Git に無い</span>")
    return ('<tr><td><a href="{href}">{title}</a><br><span class="doc-path">{path}</span></td><td>{description}</td><td class="doc-date">{date}{pending}</td></tr>'
            .format(href=href, title=html.escape(title), path=html.escape(relative), description=html.escape(description),
                    date=html.escape(committed or modified), pending=pending))


def build_catalog(root, notes_root=None):
    """docs/ の文書の一覧（分類ごと）。分類に載っていない .md は「そのほか」に出す"""
    date_by_path = _git_dates(root)
    changed = _git_changed(root)
    listed = set()
    sections = []
    total = 0
    for category, entries in DOC_CATALOG:
        rows = []
        for relative, description in entries:
            if relative.endswith("/"):
                directory = os.path.join(root, *relative.strip("/").split("/"))
                for name in sorted(os.listdir(directory)) if os.path.isdir(directory) else []:
                    child = relative + name
                    if name.lower().endswith(".md") and child not in listed and child not in {e[0] for _, es in DOC_CATALOG for e in es}:
                        rows.append(_catalog_row(root, child, _first_heading(os.path.join(directory, name)), date_by_path, changed))
                        listed.add(child)
            elif os.path.isfile(os.path.join(root, *relative.split("/"))):
                rows.append(_catalog_row(root, relative, description, date_by_path, changed))
                listed.add(relative)
        total += len(rows)
        sections.append((category, rows))
    others = []
    for directory, _, files in os.walk(root):
        for name in sorted(files):
            relative = os.path.relpath(os.path.join(directory, name), root).replace(os.sep, "/")
            if name.lower().endswith(".md") and relative not in listed:
                others.append(_catalog_row(root, relative, "（分類に載っていない文書。tools/lib/mdview.py の DOC_CATALOG に足す）", date_by_path, changed))
    if others:
        total += len(others)
        sections.append(("そのほか", others))
    manuals = [name for name in ("operation_manual.html", "manager_manual.html", "admin_manual.html") if os.path.isfile(os.path.join(root, "manual", name))]
    body = ['<h1>文書の一覧</h1>',
            '<p class="doc-note">{} 件。分類ごとに、題名・何の文書か・最後にコミットした日を出します。'
            '文書と実装の食い違いは <code>python tools/lib/md_check.py</code> で確かめます。</p>'.format(total),
            '<input id="doc-filter" type="search" placeholder="題名・ファイル名・説明で絞り込む">']
    if manuals:
        body.append('<p class="doc-note">マニュアルの HTML（画像つき）: ' + "　".join(
            '<a href="/manual/{0}">{0}</a>'.format(html.escape(name)) for name in manuals) + "</p>")
    for category, rows in sections:
        if rows:
            body.append('<h2>{}</h2><table class="doc-table"><thead><tr><th>文書</th><th>何の文書か</th><th>最終更新</th></tr></thead><tbody>{}</tbody></table>'
                        .format(html.escape(category), "".join(rows)))
    if notes_root:
        note_rows = []
        for name in sorted(os.listdir(notes_root)):
            note_path = os.path.join(notes_root, name)
            if os.path.isfile(note_path) and name.lower().endswith((".md", ".txt")):
                import datetime as _datetime
                modified = _datetime.datetime.fromtimestamp(os.path.getmtime(note_path)).strftime("%Y-%m-%d")
                title = _first_heading(note_path) if name.lower().endswith(".md") else ""
                note_rows.append('<tr><td><a href="/_notes/{href}">{name}</a></td><td>{title}</td><td class="doc-date">{date}</td></tr>'.format(
                    href=urllib.parse.quote(name), name=html.escape(name), title=html.escape(title), date=modified))
        body.append('<h2>Git の外のメモ</h2><p class="doc-note">{} にある .md・.txt（リポジトリに入れない。実在の方の名前を含むものがあるので、外に出さない）。読むだけ。</p>'
                    '<table class="doc-table"><thead><tr><th>ファイル</th><th>題名</th><th>更新</th></tr></thead><tbody>{}</tbody></table>'
                    .format(html.escape(notes_root), "".join(note_rows) or '<tr><td colspan="3">ありません</td></tr>'))
    body.append("""<style>
.doc-table{width:100%;border-collapse:collapse;margin:.4em 0 1.2em}.doc-table th,.doc-table td{border-bottom:1px solid #8884;padding:.35em .5em;text-align:left;vertical-align:top}
.doc-path{font-size:.8em;opacity:.7}.doc-date{white-space:nowrap}.doc-tag{font-size:.75em;border:1px solid #c80;border-radius:4px;padding:0 .3em;color:#c80}
.doc-note{opacity:.85}#doc-filter{width:100%;max-width:28em;padding:.4em;margin:.4em 0 .8em}pre.note-text{white-space:pre-wrap;word-break:break-word}
</style><script>
(function(){var input=document.getElementById('doc-filter');if(!input)return;input.addEventListener('input',function(){var q=input.value.toLowerCase();
document.querySelectorAll('.doc-table tbody tr').forEach(function(row){row.style.display=row.textContent.toLowerCase().indexOf(q)>=0?'':'none';});});})();
</script>""")
    return build_page("文書の一覧", "".join(body), [])


def _first_heading(path):
    try:
        with open(path, "r", encoding="utf-8-sig", errors="replace") as f:
            for _, line in zip(range(40), f):
                m = re.match(r"^#\s+(.+?)\s*#*\s*$", line)
                if m:
                    return m.group(1)
    except OSError:
        pass
    return ""


class _Server(socketserver.ThreadingMixIn, http.server.HTTPServer):
    daemon_threads = True
    allow_reuse_address = True


def serve(root, port, open_browser=True, mermaid=False, start_page=None, notes_root=None):
    handler = type("Handler", (_Handler,), {"root": os.path.abspath(root), "mermaid": mermaid,
                                            "notes_root": os.path.abspath(notes_root) if notes_root else None})
    try:
        server = _Server(("127.0.0.1", port), handler)
    except OSError as e:
        sys.exit("ポート {} を使えません（{}）。--port で別の番号を指定してください。".format(port, e))
    url = "http://127.0.0.1:{}/{}".format(server.server_address[1], start_page or "")
    print("表示: {}  （止めるときは Ctrl + C）".format(url), flush=True)
    if open_browser:
        _open_in_browser(url)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        print("\n止めました。")
    finally:
        server.server_close()


# ====================================================================
# コマンド
# ====================================================================

def main(argv=None):
    parser = argparse.ArgumentParser(
        prog="mdview",
        description="Markdown を HTML にしてブラウザーで見る（ファイル: その場で開く、フォルダ: 一覧から読む）")
    parser.add_argument("path", nargs="?", default=".", help="Markdown のファイルかフォルダ（既定: 今のフォルダ）")
    parser.add_argument("-o", "--output", help="HTML をこのファイルに書き出すだけ（ブラウザーは開かない）。画像・リンクは書き出した場所から見た相対の場所にする")
    parser.add_argument("--serve", action="store_true", help="ファイルでも、そのフォルダをサーバーで開く（リンクをたどれる）")
    parser.add_argument("--port", type=int, default=DEFAULT_PORT, help="サーバーのポート（既定: {}。0 で空いている番号）".format(DEFAULT_PORT))
    parser.add_argument("--no-open", action="store_true", help="ブラウザーを開かない（画面のない端末向け）")
    parser.add_argument("--mermaid", action="store_true", help="mermaid の図を描く（CDN から読み込むため、ネットが要る）")
    parser.add_argument("--check", action="store_true", help="-o のファイルを書き換えず、作り直したものと同じかだけを確かめる（違えば終了コード 1）")
    parser.add_argument("--notes", help="Git の外のメモのフォルダ（.md・.txt を「Git の外のメモ」として一覧に出し、読めるようにする。例: ..）")
    parser.add_argument("--embed", action="store_true", help="画像をファイルの中に入れる（-o と使う。1 つのファイルで、どこに写しても画像が出る）")
    args = parser.parse_args(argv)

    path = os.path.abspath(args.path)
    if not os.path.exists(path):
        parser.error("見つかりません: {}".format(args.path))

    if os.path.isdir(path):
        if args.output:
            parser.error("-o はファイルのときだけ使えます")
        if args.notes and not os.path.isdir(args.notes):
            parser.error("--notes のフォルダがありません: {}".format(args.notes))
        serve(path, args.port, not args.no_open, args.mermaid, notes_root=args.notes)
    elif args.serve:
        serve(os.path.dirname(path), args.port, not args.no_open, args.mermaid,
              start_page=urllib.parse.quote(os.path.basename(path)))
    else:
        if args.check and not args.output:
            parser.error("--check は -o と使います")
        return open_file(path, args.output, not args.no_open, args.mermaid, embed=args.embed, check=args.check) or 0
    return 0


if __name__ == "__main__":
    sys.exit(main())

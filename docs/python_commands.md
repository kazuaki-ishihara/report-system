# Python のコマンドの一覧

リポジトリの Python の道具と、その動かし方の一覧です。`python tools/lib/doc_maps.py` で作り直します（手で直さない）。
説明は各ファイルの頭の説明（docstring）、引数は argparse の定義から取ります。リポジトリの直下で動かします（Windows は `python`、Ubuntu は `python3`）。

- 開発の環境（ポート 8000）・検証の環境（ポート 8100）で動かすものと、サーバーの外で動かすものがあります。各コマンドの説明に従ってください。
- 確かめ（tools/test）は、ふつうは `verify_all.py` から流します。1 つだけ流すときは `--only` に工程の名前を付けます。

## 目次

- [tools/deploy](#toolsdeploy)（5）
- [tools/lib](#toolslib)（13）
- [tools/test](#toolstest)（60）

## tools/deploy

反映の一式を作る・確かめる道具

### build_diff_package.py

公開済みのサイトに、前の版からの差分だけを上げる一式を作る（DB・暗号の鍵・アカウントはそのまま残す）。

```text
python tools/deploy/build_diff_package.py --base <上げてある版のコミット> [--ref HEAD] [--site report-system]
python tools/deploy/build_diff_package.py --base <上げてある版> --site report-system_onion --no-ssh --app-dir ~/report-system/onion/app
```

| 引数 | 意味 |
|---|---|
| `--base` | サーバーに今ある版のコミット |
| `--ref` | 上げる版（既定: HEAD） |
| `--site` | サーバーのフォルダー名（~/www/<site>/。既定: report-system） |
| `--no-ssh` | SSH の無いサーバー（さくらのライトプラン）向けの手順にする。控えと DB の形は、画面のボタンで行う（K-084） |
| `--app-dir` | サーバーの app の場所（サイトのフォルダーの外に置いているとき。例: ~/report-system/onion/app）。手順書・差分公開範囲に、app/ の中身をそこに上げると書く。無ければ ~/www/<site>/app |
| `--notice` | 反映のときに出す更新のお知らせの文（app/bin/post_notice.php の形）。一式に「お知らせ.txt」として入れ、手順に 5 を足す |

### build_local_kit.py

ほかの人に渡すローカル検証環境の一式を作る（本番には使わない）。

```text
python tools/deploy/build_local_kit.py              # コミット済みの HEAD から作る
python tools/deploy/build_local_kit.py --worktree   # 作業中の変更（コミット前）も入れて作る
python tools/deploy/build_local_kit.py --no-php     # PHP を同梱しない（Linux・macOS の人に渡すとき）
python tools/deploy/build_local_kit.py --x86        # 32 ビットの Windows 用（32 ビット版の PHP を同梱。64 ビットの Windows でも動く）
```

| 引数 | 意味 |
|---|---|
| `--ref` | 作るもとのブランチ・コミット（既定 HEAD） |
| `--worktree` | 作業中の変更（コミット前）も入れる |
| `--php-dir` | 同梱する PHP のフォルダー（既定: この端末の WinGet の PHP） |
| `--no-php` | PHP を同梱しない |
| `--x86` | 32 ビットの Windows 用を作る（32 ビット版の PHP を同梱。64 ビットの Windows でも動く） |

### build_package.py

本番（さくらのレンタルサーバー）への反映用の一式を作る。

```text
python3 tools/deploy/build_package.py            # コミット済みの HEAD から作る
python3 tools/deploy/build_package.py --ref main # 指定したブランチ・コミットから作る
```

| 引数 | 意味 |
|---|---|
| `--ref` | 作るもとのブランチ・コミット（既定: HEAD） |

### check_prod.py

反映したあとの外からの確認（画面を見るだけ。ログイン・データの変更はしない）。

```text
python3 tools/deploy/check_prod.py https://toyama-mai.sakura.ne.jp/report-system
```

### rehearse_diff.py

差分の一式（build_diff_package.py が作るもの）を、公開済みのサイトに上げる手順を手元でなぞって確かめる（リハーサル）。

```text
python3 tools/deploy/rehearse_diff.py tools/deploy/output/diff_<日時>_<今の版>_<上げる版>
python3 tools/deploy/rehearse_diff.py <一式> --keep          # 作業フォルダーを残す（中を見るとき）
python3 tools/deploy/rehearse_diff.py <一式> --base 56a6983  # 今の版を指定する（既定は一式のフォルダー名から読む）
```

| 引数 | 意味 |
|---|---|
| `package` | 一式のフォルダー（tools/deploy/output/diff_<日時>_<今の版>_<上げる版>） |
| `--base` | 今サイトにある版（既定は一式のフォルダー名から読む） |
| `--php` | PHP（既定は PATH の php） |
| `--keep` | 作業フォルダーと今の版の作業ツリーを残す |

## tools/lib

何度も使う道具（文書・マニュアル・検証環境・メッセージの一覧 など）

### build_verify_env.py

検証環境（開発環境とは別の、手元で画面を試す環境）を作り直す。本番には使わない。

```text
python tools/lib/build_verify_env.py --replace            # コミット済みの HEAD から作る
python tools/lib/build_verify_env.py --replace --worktree # 作業中の変更（コミット前）も入れる
```

| 引数 | 意味 |
|---|---|
| `--target` | 置き場所（既定: リポジトリの隣の verify） |
| `--worktree` | 作業中の変更（コミット前）も入れる |
| `--replace` | 今の検証環境を消して作り直す（DB も消える） |

### clean_outputs.py

検証の出力と、作った一式の古いものを消す（リポジトリに入らない、作り直せるものだけ）。

```text
python3 tools/lib/clean_outputs.py            消すものを出すだけ（消さない）
python3 tools/lib/clean_outputs.py --yes      消す
python3 tools/lib/clean_outputs.py --keep 5 --yes
```

| 引数 | 意味 |
|---|---|
| `--keep` | 残す検証記録の回数（既定 3） |
| `--yes` | 本当に消す（付けなければ、消すものを出すだけ） |

### doc_maps.py

ファイルマップ（docs/file_map.md）と、Python のコマンドの一覧（docs/python_commands.md）を作る道具。

```text
python tools/lib/doc_maps.py            2 つの md を作り直す
python tools/lib/doc_maps.py --check    作り直したものと同じか確かめる（違えば終了コード 1）
```

| 引数 | 意味 |
|---|---|
| `--check` | 作り直したものと同じか確かめる（違えば終了コード 1） |

### goal_criteria_gen.py

コンピテンシー評価基準（app/templates/competency_criteria.xlsx）を、画面に出す表にして app/lib/goal_criteria.php に書き出す道具。

```text
python3 tools/lib/goal_criteria_gen.py           # 書き出す
python3 tools/lib/goal_criteria_gen.py --check   # 書き出したものが評価基準のファイルと合っているかだけ確かめる（自動検証で使う）
```

| 引数 | 意味 |
|---|---|
| `--check` | 書き出したものが評価基準のファイルと合っているかだけ確かめる |

### goal_template_gen.py

目標管理評価シートの様式（app/templates/goal_*.xlsx）から、G-27 目標管理が使う定数を作る道具。

```text
python3 tools/lib/goal_template_gen.py           # 書き出す
python3 tools/lib/goal_template_gen.py --check   # 書き出したものが様式と合っているかだけ確かめる（自動検証で使う）
```

| 引数 | 意味 |
|---|---|
| `--check` | 書き出したものが様式と合っているかだけ確かめる |

### manual_capture.py

操作マニュアルの画面を撮る道具（ローカル検証環境専用）。

```text
python tools/lib/manual_capture.py                 # すべての画面を撮り直す
python tools/lib/manual_capture.py --only m04      # 名前が m04 で始まる画像だけ撮り直す（準備の操作は毎回すべて行う）
python tools/lib/manual_capture.py --check         # マニュアルが使う画像がそろっているか・使っていない画像がないかだけ確かめる
python tools/lib/manual_capture.py --show          # ブラウザーを表示して撮る（どう動くかを見るとき）
```

| 引数 | 意味 |
|---|---|
| `--only` | 名前がこの文字で始まる画像だけ撮る（例: m04） |
| `--check` | 撮らずに、マニュアルが使う画像がそろっているかだけ確かめる |
| `--show` | ブラウザーを表示して撮る |
| `--php` | php の場所（省くと自動で探す） |
| `--browser-port` | 起動済みのブラウザーにつなぐ（--remote-debugging-port の番号） |

### md_check.py

MD の文書と実装の食い違いを、機械で分かる範囲で探す（読むだけ。何も変えない）。

```text
python3 tools/lib/md_check.py             # 食い違い（NG）と参考を出す。NG があれば終了コード 1
python3 tools/lib/md_check.py --quiet     # NG だけを出す
```

| 引数 | 意味 |
|---|---|
| `--quiet` | NG だけを出す（参考を出さない） |

### mdview.py

mdview: Markdown を HTML にしてブラウザーで見る道具（docs/ の設計書・マニュアルを読むため）。

```text
python3 tools/lib/mdview.py docs/operation_manual.md          # HTML にしてブラウザーで開く
python3 tools/lib/mdview.py docs                              # docs/ を一覧から読む（ローカルのサーバー）
python3 tools/lib/mdview.py docs --port 8765 --no-open        # サーバーだけ起動して URL を出す
python3 tools/lib/mdview.py docs/basic_design.md -o out.html  # HTML のファイルを書き出すだけ
python3 tools/lib/mdview.py docs/operation_manual.md -o docs/manual/operation_manual.html   # 操作マニュアルの HTML を作り直す（リポジトリに入れている。画像は隣の images/）
python3 tools/lib/mdview.py docs/operation_manual.md -o docs/manual/operation_manual.html --check   # 最新かだけを確かめる（自動検証の工程）
python3 tools/lib/mdview.py docs/operation_manual.md -o 操作マニュアル.html --embed   # 画像をファイルの中に入れる（1 つのファイルで、どこに写しても画像が出る）
python3 tools/lib/mdview.py docs --mermaid                    # mermaid の図を描く（CDN から読み込む。ネットが要る）
python3 tools/lib/mdview.py docs --notes ..                   # Git の外のメモ（仮設定.md・未着手.md・手順書の .txt）も一覧に出す
```

| 引数 | 意味 |
|---|---|
| `path` | Markdown のファイルかフォルダ（既定: 今のフォルダ） |
| `-o` `--output` | HTML をこのファイルに書き出すだけ（ブラウザーは開かない）。画像・リンクは書き出した場所から見た相対の場所にする |
| `--serve` | ファイルでも、そのフォルダをサーバーで開く（リンクをたどれる） |
| `--port` | — |
| `--no-open` | ブラウザーを開かない（画面のない端末向け） |
| `--mermaid` | mermaid の図を描く（CDN から読み込むため、ネットが要る） |
| `--check` | -o のファイルを書き換えず、作り直したものと同じかだけを確かめる（違えば終了コード 1） |
| `--notes` | Git の外のメモのフォルダ（.md・.txt を「Git の外のメモ」として一覧に出し、読めるようにする。例: ..） |
| `--embed` | 画像をファイルの中に入れる（-o と使う。1 つのファイルで、どこに写しても画像が出る） |

### msg_catalog.py

メッセージ（画面に出す文言）の一覧を作る・確かめる道具（詳細設計書 G17_messages.md）。

```text
python3 tools/lib/msg_catalog.py          # 一覧を作り直す
python3 tools/lib/msg_catalog.py --check  # 一覧が最新か、msg() に文字列以外を渡していないかを確かめる（自動検証で使う）
```

| 引数 | 意味 |
|---|---|
| `--check` | 一覧が最新かを確かめるだけ（書き換えない） |

### php_version_check.py

PHP のバージョンを調べ、新しい版があるか・ダウンロード（入れ替え）したほうがよいかを出す。取ってくると答えたら適用までする。

```text
python3 tools/lib/php_version_check.py                       この端末の PHP を調べ、php.net の最新版と比べる
python3 tools/lib/php_version_check.py --php C:\path\php.exe  調べる PHP を指定する
python3 tools/lib/php_version_check.py --prod-web 8.3.20 --prod-cli 8.3.20
python3 tools/lib/php_version_check.py --download 8.3        8.3 系の最新版を取ってきて、この端末の既定の PHP にする（確かめてから）
python3 tools/lib/php_version_check.py --download 8.3 --arch x86   Windows: 32 ビット版（ローカル検証環境の一式 --x86 が同梱する PHP）
python3 tools/lib/php_version_check.py --download 8.6 --no-apply   取ってくるだけ（互換の確認用。既定の PHP は変えない）
python3 tools/lib/php_version_check.py --restore             Windows: 直前の適用を取り消す
```

| 引数 | 意味 |
|---|---|
| `--php` | 調べる PHP（省くと、この端末で見つかる PHP をすべて調べる） |
| `--prod-web` | 本番の画面で動く PHP の版（コントロールパネルの「言語のバージョン設定」） |
| `--prod-cli` | 本番のコマンドで動く PHP の版（サーバーで php -v） |
| `--download` | この系列（8.3・8.6 など）の最新版を取ってきて適用する（Windows: zip を展開。Linux: apt） |
| `--no-apply` | 取ってくるだけで、既定の PHP にしない（互換の確認用） |
| `--arch` | Windows: 取ってくる PHP のビット数（省くと調べた PHP に合わせる。無ければ x64） |
| `--nts` | Windows: スレッドセーフでない版（NTS）を取ってくる（省くと調べた PHP に合わせる） |
| `--dest` | Windows: 展開する場所（既定: リポジトリの親のフォルダー） |
| `--restore` | Windows: 直前の適用を取り消す（環境変数をもとに戻す） |
| `--yes` | 取ってくる・適用するの確かめを聞かない |

### project_ledger.py

案件台帳: 案件コードと、システムに入れない案件の情報（客先名・案件名・期間）を、手元で管理する道具。

```text
python3 tools/lib/project_ledger.py --ledger ~/report-ledger/project_ledger.sqlite init
python3 tools/lib/project_ledger.py --ledger … import-system projects_20261113-1000.csv
python3 tools/lib/project_ledger.py --ledger … set P-0001 --customer "（客先名）" --project-name "在庫管理の改修" --start 2026-04-01
python3 tools/lib/project_ledger.py --ledger … end P-0001 --end 2026-12-31
python3 tools/lib/project_ledger.py --ledger … list
python3 tools/lib/project_ledger.py --ledger … check          # 食い違いの一覧（あれば終了コード 1）
python3 tools/lib/project_ledger.py --ledger … history P-0001
python3 tools/lib/project_ledger.py --ledger … export-csv ledger.csv
```

| 引数 | 意味 |
|---|---|
| `csv_path` | — |
| `code` | — |
| `code` | — |
| `code` | — |
| `output_path` | — |
| `--ledger` | 台帳のファイル（リポジトリの外。環境変数 PROJECT_LEDGER_PATH でも指定できる） |
| `--customer` | 客先名 |
| `--project-name` | 案件名 |
| `--start` | 開始日 YYYY-MM-DD |
| `--end` | 終了日 YYYY-MM-DD（空にするときは ""） |
| `--note` | 備考 |
| `--create` | 台帳にない案件を作る（ふつうは import-system で足す） |
| `--end` | 終了日 YYYY-MM-DD |

### ui_watch.py

画面の自動操作を、ブラウザーを表示して見学する道具（ローカル検証環境専用）。

```text
python tools/lib/ui_watch.py                     # 既定の速さ（1 操作 0.8 秒）で見学する
python tools/lib/ui_watch.py --slow 1.5          # もっとゆっくり
python tools/lib/ui_watch.py --suite check       # 1 本だけ（check・misc・session・chat）
python tools/lib/ui_watch.py --keep-open         # 終わったあともブラウザーを開いたままにする
python tools/lib/ui_watch.py --browser-port 29777  # 起動済みの Edge（--remote-debugging-port）につなぐ
```

| 引数 | 意味 |
|---|---|
| `--slow` | 1 操作ごとに待つ秒数（既定 0.8） |
| `--keep-open` | 終わったあともブラウザーを閉じない |
| `--browser-port` | 起動済みのブラウザーにつなぐ（--remote-debugging-port の番号） |
| `--php` | php の場所（省くと自動で探す） |
| `--suite` | 見学する画面の自動操作（既定 all: 4 本すべて） |
| `--db` | 見学で作り直す DB（既定 app/data/watch.sqlite。見る用の記録を残したいときは別の名前にする） |

### verify_view.py

verify_view: 自動検証（tools/test/verify_all.py）の経過と結果を見る道具。

```text
python3 tools/lib/verify_view.py                       # このリポジトリの最新の検証（流している途中なら経過）
python3 tools/lib/verify_view.py --watch               # 5 秒ごとに表示し直す（Ctrl + C で終わる。--watch 10 で 10 秒ごと）
python3 tools/lib/verify_view.py --list                # 過去の検証の一覧（新しい順に 20 回。--list 50 で 50 回）
python3 tools/lib/verify_view.py --run 20261127_121321 # 指定した回
python3 tools/lib/verify_view.py --root ../dev8_3 --root .   # いくつかのリポジトリ（作業ツリー）をまとめて見る
python3 tools/lib/verify_view.py --ng                  # NG の行をすべて出す（既定は 10 行まで）
```

| 引数 | 意味 |
|---|---|
| `--root` | リポジトリ（作業ツリー）の場所。何回でも付けられる（既定: この道具のあるリポジトリ） |
| `--watch` | 指定した秒ごとに表示し直す（既定 5 秒。Ctrl + C で終わる） |
| `--list` | 過去の検証の一覧（新しい順。既定 20 回） |
| `--run` | 見る回の日時（例: 20261127_121321。既定は最新） |
| `--ng` | NG の行をすべて出す |

## tools/test

自動の確かめ（verify_all.py から流す）と、そのテストデータ

### branch_coverage.py

自動検証が通っていない分岐を出す（未検証を NG にする）。

```text
python3 tools/test/branch_coverage.py [--php <php>] [--keep]
```

| 引数 | 意味 |
|---|---|
| `--php` | — |
| `--keep` | 写しを残す（調べるとき） |
| `--only` | verify_all.py の --only（一部だけ流して調べるとき。判定には使えない） |

### cdp.py

Chrome / Edge を操作する最小限の部品（Chrome DevTools Protocol）。

部品です（直接は動かさない。ほかの道具が import して使う）。

### check_action_coverage.py

画面の操作が、自動検証に入っているかを確かめる（検証の入れ忘れを NG にする）。

```text
python3 tools/test/check_action_coverage.py [--list]
```

### check_db_secrets.py

DB に秘密の値・平文の自由記述が残っていないかを確かめる（読み取り専用）。

```text
python3 tools/test/check_db_secrets.py app/data/dev.sqlite
```

### check_menu_logout.py

メニューの「ログアウト」が、いろいろな画面の大きさで押せるかを確かめる（ローカル検証環境専用）。

```text
python tools/test/check_menu_logout.py
```

### check_office.py

出力（G-10）の xlsx と CSV を、表計算のソフトで実際に開いて確かめる（ローカル検証環境専用。Windows の Excel を使う）。

```text
python3 tools/test/check_office.py --php <php.exe>
```

| 引数 | 意味 |
|---|---|
| `--php` | — |

### check_outputs.py

出力の一斉チェック（検証環境向け）。動いているサーバーに対して、出力をすべて取り出して確かめる。

```text
python tools/test/check_outputs.py --base http://127.0.0.1:8100 --db <検証環境>/app/data/dev.sqlite --prepare --out <PDF の置き場所>
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--prepare` | 確かめに使うデータを足す |
| `--out` | 印刷用の画面の PDF の置き場所 |
| `--no-pdf` | — |

### check_regex_anchors.py

正規表現の入力の確かめが、文字列全体の先頭・末尾（\A・\z）で書かれているかを確かめる（詳細設計書 共通編）。

```text
python3 tools/test/check_regex_anchors.py
```

### check_superglobals.py

スーパーグローバル変数を、型を確かめずに文字列・数にしていないか。

```text
python3 tools/test/check_superglobals.py
```

### dev_code.py

ローカル検証環境のテスト用利用者のログイン情報と、今の 2 段階認証のコードを表示する。

```text
python3 tools/test/dev_code.py            # 全員
python3 tools/test/dev_code.py kacho_a    # 1 人
```

### lib_http.py

検証の道具の共通部品（Python 3.8 以上の標準ライブラリだけ）。

部品です（直接は動かさない。ほかの道具が import して使う）。

### php_compat_check.py

新しい PHP（8.4・8.5・8.6 など）で、このシステムのコードが動くかを調べる。Windows・Linux 共通。

```text
python3 tools/test/php_compat_check.py --php C:\ReportSystem\php-8.6.0-x64\php.exe
python3 tools/test/php_compat_check.py --php /usr/bin/php8.6
python3 tools/test/php_compat_check.py --php /usr/bin/php8.6 --verify                    自動検証も、その PHP で流す
python3 tools/test/php_compat_check.py --php /usr/bin/php8.6 --verify --only G-05,G-10   流す工程をしぼる
```

| 引数 | 意味 |
|---|---|
| `--php` | 調べる PHP の実行ファイル |
| `--target` | 書き方の確認の目当ての系列（8.6 など。省くと --php の版） |
| `--verify` | 自動検証も、その PHP で流す（時間がかかる） |
| `--only` | --verify で流す工程・画面の番号（verify_all.py の --only と同じ） |

### screen_gallery.py

画面の目視確認の道具（ローカル検証環境専用）。

```text
python tools/test/screen_gallery.py --db app/data/dev.sqlite
python tools/test/screen_gallery.py --db app/data/dev.sqlite --themes light,dark,sakura --roles ippan_a1,kacho_a
python tools/test/screen_gallery.py --db app/data/dev.sqlite --themes light,cud --vision none,deuteranopia,protanopia --screens G-08
python tools/test/screen_gallery.py --db app/data/dev.sqlite --screens G-22 --roles kacho_a,admin01,hosa01   # 画面を絞る
python tools/test/screen_gallery.py --db app/data/dev.sqlite --browser-port 29777   # 起動済みの Edge につなぐ
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | ローカルの DB（app/data/dev.sqlite）。報告の番号を調べるのに読む |
| `--out` | 出力先（既定: tools/test/output/画面一覧/<日時>） |
| `--roles` | 撮る役割のログイン ID（カンマ区切り）。使える ID:  |
| `--widths` | pc,mobile |
| `--themes` | light,dark,sakura,yozakura,yozakura2,wakaba,wakaba2,cud |
| `--vision` | 色覚の型の見え方を真似て撮る（カンマ区切り）: none,protanopia,deuteranopia,tritanopia,achromatopsia。例: --themes light,cud --vision none,deuteranopia |
| `--screens` | 撮る画面の番号（カンマ区切り。例: G-22）。空ならすべて |
| `--no-prepare` | 見本の報告を作らない |
| `--show` | ブラウザーを表示して実行する |
| `--browser-port` | 起動済みのブラウザー（--remote-debugging-port）につなぐ |

### smoke_actions.py

検証に入っていなかった操作の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_actions.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_additions.py

あとから足した機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_additions.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_admin_check.py

管理のアカウントの点検（K-080。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_admin_check.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_auth.py

ログイン・2 段階認証・アカウント設定の確認（ローカル検証環境専用）。

```text
python3 tools/test/smoke_auth.py --base http://127.0.0.1:8000         --login admin01 --temp-password XXXX
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--login` | — |
| `--temp-password` | — |
| `--new-password` | — |
| `--lock-user` | — |
| `--admin` | ログインする利用者が管理者のとき |

### smoke_cli.py

コマンド（app/bin/）の確認。使い捨ての DB で動かす（--db）。サーバーは使わない。

```text
python3 tools/test/smoke_cli.py --php <php> --db app/data/verify.sqlite
```

| 引数 | 意味 |
|---|---|
| `--php` | — |
| `--db` | — |
| `--base` | — |

### smoke_codes_issue.py

予備のコードの発行（G-14。補佐（開発担当）だけ）を、ほかの人が使えないことの確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_codes_issue.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_concurrent.py

兼務（G-23・G-14 §6.8）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_concurrent.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_conduct.py

人から人への文の困った書き込みを止める（K-083。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_conduct.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_conveniences.py

便利機能 A〜J の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_conveniences.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_copy.py

過去の報告から写す機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。G-04 §4.4。

```text
python3 tools/test/smoke_copy.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_db_maint.py

ライトプラン（SSH なし）での DB の保守（G-28 §10・K-084。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_db_maint.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--php` | — |

### smoke_deputy.py

システム管理者補佐の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。K-043

```text
python3 tools/test/smoke_deputy.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_edges.py

設計書で「自動の検証でまだ試していないもの」とされていた項目の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_edges.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite --php <php.exe>
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--php` | 同時の新規作成で、もう 1 本サーバーを立てるための PHP |

### smoke_expenses.py

G-26 通勤定期代の精算の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_expenses.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_faq_csv.py

よくある質問の CSV（G-25 §2.19。K-076）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_faq_csv.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_features.py

便利機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_features.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_fields.py

項目マスタ（G-12）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_fields.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_fixes.py

課題の対応の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_fixes.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_get_arrays.py

GET の項目に配列を送っても 500 にしないの確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_get_arrays.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_goals.py

G-27 目標管理の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_goals.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_inputs.py

すべての入力欄の種類と、通っていなかった通常の機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_inputs.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_key_rotation.py

暗号化の鍵の入れ替え（app/bin/rotate_key.php。共通編 §8.2.1。ローカル検証環境専用）。

```text
python3 tools/test/smoke_key_rotation.py --db app/data/verify.sqlite --php <php>
```

| 引数 | 意味 |
|---|---|
| `--base` | 使わない（自分でサーバーを立てる） |
| `--db` | 使わない（写しの DB を使う） |
| `--php` | — |

### smoke_limits.py

時間切れ・同時の保存・上限・壊れたデータ・Web から呼ばれたコマンドの確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_limits.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite --php <php>
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--php` | — |

### smoke_maintenance.py

本番のデータの保守 第 1 段: 調べる入口（G-28・K-079。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_maintenance.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_messages.py

メッセージ（G-17）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_messages.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_more.py

段階 2・3 の機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_more.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_org.py

組織まわりの確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_org.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_project_ledger.py

案件台帳の道具（tools/lib/project_ledger.py）と、G-13 の案件の一覧の CSV 出力の確認（ローカル検証環境専用）。

```text
python3 tools/test/smoke_project_ledger.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_rank_view.py

役職の順位で報告を見る範囲の確認（K-085。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_rank_view.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_refusals.py

断る処理の確認（誤った入力・無い番号・権限のない人・状態が合わない操作）。ローカル検証環境専用。dev_seed.php の直後に実行する。

```text
python3 tools/test/smoke_refusals.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_reports.py

報告の流れの確認（ローカル検証環境専用。tools/test/dev_seed.php のデータが前提）。

```text
python3 tools/test/smoke_reports.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_requests.py

要望・依頼（G-22）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。K-044

```text
python3 tools/test/smoke_requests.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_rest.py

通っていなかった画面・状態の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_rest.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite --php <php>
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--php` | — |

### smoke_screens.py

設計書の「検証の観点」のうち、ほかの検証で確かめていなかった項目の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_screens.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_security.py

予備のコードの確認・復旧コード・凍結と再初期化・全員の総入れ替え（K-075。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_security.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--php` | PHP の場所（テストデータの利用者のパスワードをそろえるときに使う） |

### smoke_session_site.py

同じサーバーの別のサイトのログイン（セッション）を流用できないこと（APP-123。ローカル検証環境専用）。

```text
python3 tools/test/smoke_session_site.py --db app/data/verify.sqlite --php <php>
```

| 引数 | 意味 |
|---|---|
| `--base` | 使わない（自分でサーバーを立てる） |
| `--db` | 使わない（写しの DB を使う） |
| `--php` | — |

### smoke_sessions.py

アクセス中の利用者（G-28 §11・K-093。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_sessions.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_specialist.py

専門職（技師・担当課長・担当部長）の確認（K-074。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_specialist.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_surveys_all.py

全課共通の臨時の調査の確認（K-066。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_surveys_all.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_tanka.py

業務の振り返り（G-29。単価改定申請書の材料。dev_ono_check8_3_tanka の試作）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_tanka.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_theme.py

自分の色（G-16 §4.6。K-046）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_theme.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### smoke_viewpoints.py

設計書の「検証の観点」と確かめを 1 つずつ突き合わせて見つかった、残りの観点の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/smoke_viewpoints.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |

### ui_chat.py

チャットの返し分け・通信の失敗・古いブラウザー向けの代わりの処理（画面。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/ui_chat.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--show` | — |
| `--slow` | 見学用: 1 操作ごとに待つ秒数（tools/lib/ui_watch.py が付ける） |
| `--browser-port` | 起動済みのブラウザー（--remote-debugging-port）につなぐ |
| `--keep-open` | 終わったあともブラウザーを閉じない（見学用） |

### ui_check.py

画面の自動操作検証（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/ui_check.py --base http://127.0.0.1:8000 --db app/data/dev.sqlite --out tools/test/output/ui [--show]
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--out` | — |
| `--show` | ブラウザーを表示して実行する（目視で確認するとき） |
| `--browser-port` | 起動済みのブラウザー（--remote-debugging-port）につなぐ |
| `--slow` | 見学用: 操作の前に枠を付けてこの秒数だけ待ち、結果を画面の下に字幕で出す（例: 0.8） |
| `--keep-open` | 終わったあともブラウザーを閉じない（見学用） |

### ui_misc.py

画面の補助の残り（コピー・言葉の照合・項目の編集・1 問ずつ・部品が無いとき。ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/ui_misc.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--show` | — |
| `--slow` | 見学用: 1 操作ごとに待つ秒数（tools/lib/ui_watch.py が付ける） |
| `--browser-port` | 起動済みのブラウザー（--remote-debugging-port）につなぐ |
| `--keep-open` | 終わったあともブラウザーを閉じない（見学用） |

### ui_session.py

自動保存・ログイン切れ・画面の中の送信の検証（ローカル検証環境専用。dev_seed.php の直後に実行する）。

```text
python3 tools/test/ui_session.py --base http://127.0.0.1:8000 --db app/data/verify.sqlite
```

| 引数 | 意味 |
|---|---|
| `--base` | — |
| `--db` | — |
| `--show` | — |
| `--slow` | 見学用: 1 操作ごとに待つ秒数（tools/lib/ui_watch.py が付ける） |
| `--browser-port` | 起動済みのブラウザー（--remote-debugging-port）につなぐ |
| `--keep-open` | 終わったあともブラウザーを閉じない（見学用） |

### verify_all.py

自動検証: 構文・互換性・秘密の確認と、すべての検証スクリプトをまとめて流し、記録を残す。

```text
python3 tools/test/verify_all.py              # 自動検証
python3 tools/test/verify_all.py --ui         # 画面の自動操作検証も行う（Chrome / Edge / Chromium が必要）
python3 tools/test/verify_all.py --ui --show  # ブラウザーを表示して目視で確認する
python3 tools/test/verify_all.py --only G-25,G-16   # その画面の確かめを含む工程だけ流す（工程の名前 auth なども使える）
python3 tools/test/verify_all.py --list       # 工程と、工程ごとの画面の番号を出す（流さない）
```

| 引数 | 意味 |
|---|---|
| `--php` | — |
| `--ui` | 画面の自動操作検証も行う |
| `--show` | 自動操作検証でブラウザーを表示する |
| `--browser-port` | 起動済みのブラウザーにつなぐ（--remote-debugging-port の番号） |
| `--skip` | 省く工程（カンマ区切り）:  |
| `--only` | 流す工程（カンマ区切り）。工程の名前か画面の番号（G-25 など。その画面の確かめを含む工程） |
| `--list` | 工程と、工程ごとの画面の番号を出して終わる（流さない） |


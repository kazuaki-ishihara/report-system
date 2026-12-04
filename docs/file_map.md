# ファイルマップ

リポジトリの各ファイルが何をするものかの一覧です。`python tools/lib/doc_maps.py` で作り直します（手で直さない）。
説明は、各ファイルの頭の説明（Python の docstring・PHP の頭の見出し・シェルとバッチの頭のコメント・Markdown の最初の見出し）から取ります。
フォルダーの構成の考え方は [共通編 §1](detailed_design/00_common.md) と [システムの構成](system_architecture.md) を見てください。

## 目次

- [（直下）](#直下)（5）
- [app](#app)（2）
- [app/bin](#appbin)（9）
- [app/config](#appconfig)（2）
- [app/lib](#applib)（45）
- [app/pages](#apppages)（58）
- [app/templates](#apptemplates)（6）
- [app/views](#appviews)（55）
- [docs](#docs)（13）
- [docs/detailed_design](#docsdetailed_design)（32）
- [docs/manual](#docsmanual)（3）
- [public](#public)（12）
- [public/admin](#publicadmin)（21）
- [public/css](#publiccss)（2）
- [public/expenses](#publicexpenses)（3）
- [public/export](#publicexport)（1）
- [public/goals](#publicgoals)（5）
- [public/js](#publicjs)（1）
- [public/reflection](#publicreflection)（4）
- [public/reports](#publicreports)（7）
- [public/requests](#publicrequests)（2）
- [public/status](#publicstatus)（2）
- [public/surveys](#publicsurveys)（5）
- [tools/2fa](#tools2fa)（24）
- [tools/deploy](#toolsdeploy)（6）
- [tools/lib](#toolslib)（15）
- [tools/test](#toolstest)（78）

## （直下）

リポジトリの直下

| ファイル | 何をするものか |
|---|---|
| `.gitattributes` | 改行の形などの Git の扱い |
| `.gitignore` | Git に入れないファイルの一覧（鍵・DB・設定の上書き・出力など） |
| `公開操作指示書.txt` | 月次報告システム 本番公開の操作指示書（課長向け） |
| `公開範囲.txt` | 月次報告システム 本番の配置と公開範囲 |
| `本番更新の操作指示書_20261118.txt` | 月次報告システム 本番更新の操作指示書（課長向け） |

## app

公開しない本体（本番はサイトの app/。.htaccess で外から開かせない）

| ファイル | 何をするものか |
|---|---|
| `.htaccess` | app/ を外から開かせない（Require all denied） |
| `bootstrap.php` | すべての入り口が最初に読む（詳細設計書 共通編 §3） |

## app/bin

サーバーで動かすコマンド（移行・バックアップ・予約の反映・取り込み・鍵の入れ替え）

| ファイル | 何をするものか |
|---|---|
| `backup.php` | DB のバックアップを作る（コマンドラインで実行。便利機能 H） |
| `create_user.php` | 利用者を作る（最初の管理者を作るときなど。コマンドラインで実行） |
| `import_tomato.php` | tomato（dev_hasimoto のシステム）の DB を、この DB に取り込む（コマンドラインで実行。一度だけ） |
| `migrate.php` | テーブルの作成・更新と、暗号化の鍵の作成（コマンドラインで実行） |
| `migrate_legacy.php` | 既存の Web 版のデータを移行する（詳細設計書 DB 編 §6。コマンドラインで実行） |
| `post_notice.php` | 更新のお知らせ（G-24）を、反映のときにコマンドで出す（コマンドラインで実行） |
| `rotate_key.php` | 暗号化の鍵の入れ替え（詳細設計書 共通編 §8.2.1。コマンドラインで実行） |
| `run_schedules.php` | 予約した日が来た組織の改訂を反映する（コマンドラインで実行。便利機能 G） |
| `seed_template.php` | 初期の様式を登録する（基本設計書 §9.5。コマンドラインで実行） |

## app/config

設定（config.local.php で環境ごとに上書き。上書きはリポジトリに入れない）

| ファイル | 何をするものか |
|---|---|
| `config.local.example.php` | ローカル検証環境の設定のひな形（このファイル自体は読み込まれない） |
| `config.php` | 設定（詳細設計書 共通編 §12） |

## app/lib

共通の処理（権限・DB・暗号化・画面の部品の組み立て・よくある質問 など）

| ファイル | 何をするものか |
|---|---|
| `account_security.php` | 予備のコードの確認・復旧コード・アカウントの凍結と再初期化・全員の総入れ替え（G-14 §6.11・K-075） |
| `active_session.php` | アクセス中の利用者（G-28 §11。K-093） |
| `admin.php` | 管理画面の共通の処理 |
| `admin_check.php` | 管理のアカウントの点検（G-14 §6.12・K-080） |
| `audit_log.php` | 記録（詳細設計書 共通編 §13）。中身（値・コメント・パスワード）は入れない。 |
| `auth.php` | 認証（パスワード、ロック、2 段階認証、予備のコード、端末の記憶） |
| `backup.php` | バックアップ（便利機能 H。G-21 §7） |
| `conduct.php` | 人から人への文の困った書き込みを止める（共通編 §16・K-083） |
| `conduct_alert.php` | 困った書き込みの知らせ（共通編 §16・K-083 の第 2 段） |
| `crypto.php` | 暗号化（詳細設計書 共通編 §8） |
| `csrf.php` | CSRF（詳細設計書 共通編 §6） |
| `db.php` | DB（詳細設計書 DB 編 §1） |
| `db_maint.php` | ライトプラン（SSH なし）での DB の保守（G-28 §10・K-084） |
| `db_maint_format.php` | ライトプラン（SSH なし）での DB の保守（K-084）: 写しと取り込みのファイルの形 |
| `expense.php` | G-26 通勤定期代の精算（詳細設計書 G26_expenses.md。K-063） |
| `export.php` | 横並び・まとめのデータと、出力（印刷用画面・xlsx・CSV）（詳細設計書 G-09・G-10） |
| `faq_chat_log.php` | よくある質問のチャットの記録（G-25 §2.7。操作の記録 access_logs とは別に持つ）。 |
| `faq_csv.php` | よくある質問の CSV（G-25 §2.19。K-076） |
| `faq_standard.php` | 標準のよくある質問（G-25 §2.4）。操作マニュアル（docs/operation_manual.md）の全章から、想定される質問をまとめたもの。 |
| `form.php` | 様式の仕組み（項目マスタから入力画面を組み立て、確認し、表示する） |
| `goal.php` | G-27 目標管理（詳細設計書 G27_goals.md。K-064） |
| `goal_criteria.php` | G-27 目標管理: コンピテンシー評価基準（app/templates/competency_criteria.xlsx）を画面に出す表。手で直さない。 |
| `goal_templates.php` | G-27 目標管理: 様式（app/templates/goal_*.xlsx）から作った定数。手で直さない。 |
| `html.php` | 画面の出力（エスケープ、共通のヘッダー、テンプレート、メッセージ） |
| `maintenance.php` | メンテナンス中の表示（便利機能 F。G-21 §7） |
| `message.php` | メッセージ（画面に出す文言）の管理（詳細設計書 G17_messages.md） |
| `messages_catalog.php` | 変えられる文言の一覧（tools/lib/msg_catalog.py が作る。手で直さない） |
| `notice.php` | 更新のお知らせ（便利機能 A。G-24）・よくある質問（便利機能 J。G-25）・画面ごとの使い方（便利機能 I） |
| `org_csv.php` | 組織の一括の入れ替え（CSV）（詳細設計書 G14_org_users.md §6.8） |
| `perm.php` | 権限の判定（詳細設計書 共通編 §10） |
| `reminder.php` | 報告の提出のお知らせ（画面の中だけ。メールは使わない。共通編 §11・G-08 §6.3） |
| `report.php` | 月次報告の共通の処理 |
| `request_key.php` | 送信の番号（二重登録の防止。詳細設計書 共通編 §7） |
| `retention.php` | 保管期限と後片付け（詳細設計書 DB 編 §5） |
| `role.php` | ホームに本人だけに出す「あなたの役割と権限」（詳細設計書 G03_home.md §4.4） |
| `schema.php` | テーブルの作成（詳細設計書 DB 編 §3） |
| `search.php` | 報告の検索（詳細設計書 G20_search.md、共通編 §8.3） |
| `session.php` | セッションとログイン状態（詳細設計書 共通編 §3・§5） |
| `support_request.php` | G-22 要望・依頼（課長・確認者 → システム管理者・補佐）（詳細設計書 G22_support_requests.md） |
| `survey.php` | 臨時の調査の共通の処理（詳細設計書 G07・G11） |
| `system_status.php` | 本番のデータの保守 第 1 段: 調べる入口（G-28・K-079） |
| `tanka.php` | G-29 業務の振り返り（単価改定申請書の材料。詳細設計書 G29_tanka.md。dev_ono_check8_3_tanka だけの試作） |
| `totp.php` | 2 段階認証（TOTP。RFC 6238: HMAC-SHA1、30 秒、6 桁） |
| `user_theme.php` | 自分の色（G-16 §4.6。K-046）: 土台（明るい／暗い）・強調の色・背景の色を利用者が選ぶ。 |
| `util.php` | 共通の小さな関数 |

## app/pages

画面ごとの処理（入力の確かめ・保存・画面に渡す値）

| ファイル | 何をするものか |
|---|---|
| `account.php` | G-16 アカウント設定（詳細設計書 G16_account.md） |
| `account_check.php` | G-16 §4.7 管理のアカウントの点検（ふだんのアカウントで開く。K-080） |
| `admin_db_maint.php` | G-28 §10 DB の保守（ライトプラン。K-084）と、補佐（開発担当）の保守の承認（K-079 の第 2 段・K-091） |
| `admin_errors.php` | G-28 エラーの記録（K-079 の第 1 段）。システム管理者と補佐（開発担当）だけ。スマホ・タブレットでも見られる（CSV は PC から） |
| `admin_faq_logs.php` | よくある質問の記録（G-25 §2.7）。チャットで聞かれた質問と返した答えを見て、よくある質問の改善に使う。 |
| `admin_field_edit.php` | G-12 項目マスタ: 項目の作成・編集・プレビュー（詳細設計書 G12_fields.md §5・§6） |
| `admin_field_options.php` | G-12 項目マスタ: 共通の選択式の項目の、課ごとの選択肢（詳細設計書 G12_fields.md §6.5） |
| `admin_fields.php` | G-12 項目マスタ: 一覧・並べ替え・有効/無効（詳細設計書 G12_fields.md） |
| `admin_home.php` | G-21 管理のトップ（詳細設計書 G21_admin_home.md） |
| `admin_logs.php` | G-15 記録の閲覧（詳細設計書 G15_logs.md）。CSV 出力は G-10 と同じ形式。 |
| `admin_messages.php` | G-17 メッセージ（詳細設計書 G17_messages.md） |
| `admin_notices.php` | G-24 更新のお知らせ（便利機能 A）。管理者・補佐が書き、表示の期間の間、全員のホームに出す。 |
| `admin_org.php` | G-14 組織・ユーザーの管理: 課・確認者・注意の言葉（詳細設計書 G14_org_users.md） |
| `admin_projects.php` | G-13 案件の管理（詳細設計書 G13_projects.md） |
| `admin_security.php` | G-14 §6.11 アカウントの凍結・全員の総入れ替え（システム管理者・補佐（開発担当）だけ。K-075） |
| `admin_sessions.php` | G-28 §11 アクセス中の利用者（K-093）。システム管理者と補佐の全員 |
| `admin_system.php` | G-28 システムの状態（K-079 の第 1 段）。システム管理者と補佐（開発担当）だけ。スマホ・タブレットでも見られる |
| `admin_trash.php` | G-15 削除データ: 削除した報告・コメント・臨時の調査を戻す（詳細設計書 G15_logs.md §6.2） |
| `admin_user_edit.php` | G-14 ユーザーの追加・編集（詳細設計書 G14_org_users.md） |
| `comment_list.php` | G-18 コメントの一覧（詳細設計書 G18_comments.md） |
| `comment_templates.php` | G-19 コメントの定型文（詳細設計書 G19_comment_templates.md） |
| `conduct.php` | 困った書き込みの知らせ（共通編 §16・K-083 の第 2 段） |
| `department_manage.php` | G-23 課の管理（課長が自分の課を管理する。詳細設計書 G23_department_manage.md。K-042） |
| `expense_download.php` | G-26 通勤定期代の精算: 精算書を、元の様式の Excel（.xlsx）で受け取る（詳細設計書 G26_expenses.md） |
| `expense_edit.php` | G-26 通勤定期代の精算: 精算書を作る・直す・消す（通勤定期だけを受け付ける）（詳細設計書 G26_expenses.md） |
| `expense_list.php` | G-26 通勤定期代の精算: 自分の精算書の一覧（詳細設計書 G26_expenses.md） |
| `export.php` | G-10 出力（詳細設計書 G10_export.md） |
| `faq.php` | G-25 よくある質問（便利機能 J）。全員が見られる。管理者・補佐が質問と答えを書く。 |
| `goal_criteria.php` | G-27 目標管理: コンピテンシー評価基準を見る（詳細設計書 G27_goals.md §3.5） |
| `goal_download.php` | G-27 目標管理: シートを、会社の様式の Excel（.xlsx）で受け取る（詳細設計書 G27_goals.md） |
| `goal_download_all.php` | G-27 目標管理: 課長が、課の人のその年度のシートをまとめて受け取る（zip。詳細設計書 G27_goals.md） |
| `goal_edit.php` | G-27 目標管理: シートを見る・書く・評価する・コメントする・面談を記録する（詳細設計書 G27_goals.md） |
| `goal_list.php` | G-27 目標管理: 一覧（詳細設計書 G27_goals.md） |
| `home.php` | G-03 ホーム（詳細設計書 G03_home.md） |
| `login.php` | G-01 ログイン（詳細設計書 G01_login.md） |
| `logout.php` | ログアウト（POST のみ。端末の記憶は残す） |
| `password_reset.php` | G-02 パスワードの再設定（詳細設計書 G02_password_reset.md） |
| `report_act.php` | G-05 報告の詳細: コメント・返信・解決・削除、チェック、確認完了（詳細設計書 G05_report_detail.md §6） |
| `report_edit.php` | G-04 報告の作成・編集: 画面（詳細設計書 G04_report_edit.md） |
| `report_mine.php` | G-06 自分の報告一覧（詳細設計書 G06_my_reports.md）。本文は出さない。 |
| `report_save.php` | G-04 報告の作成・編集: 保存・提出・取り下げ・削除・自動保存（詳細設計書 G04_report_edit.md §6） |
| `report_view.php` | G-05 報告の詳細（詳細設計書 G05_report_detail.md） |
| `search.php` | G-20 報告の検索（詳細設計書 G20_search.md） |
| `session_check.php` | ログインの状態の確認（詳細設計書 共通編 §11.3.1） |
| `status_compare.php` | G-09 横並び表示・状況のまとめ（詳細設計書 G09_compare.md） |
| `status_index.php` | G-08 提出状況（詳細設計書 G08_status.md）。中身は出さない。 |
| `support_request_list.php` | G-22 要望・依頼の一覧と、新しく出す（詳細設計書 G22_support_requests.md §6.1・§6.2） |
| `support_request_view.php` | G-22 要望・依頼の詳細とやり取り（詳細設計書 G22_support_requests.md §6.3〜§6.5） |
| `survey_answer.php` | G-07 臨時の調査への回答（詳細設計書 G07_survey_answer.md） |
| `survey_edit.php` | G-11 臨時の調査の作成・編集・公開・締め切り・複製・削除（詳細設計書 G11_survey_manage.md） |
| `survey_manage.php` | G-11 臨時の調査の管理: 一覧（詳細設計書 G11_survey_manage.md） |
| `survey_result.php` | G-11 臨時の調査の結果（回答の一覧・集計） |
| `survey_results.php` | G-11 調査の結果（一覧）: 部長以上・依頼元の担当が、結果を見られる全課共通の調査を選ぶ（K-067） |
| `tanka_download.php` | G-29 業務の振り返り: 単価改定申請書（会社の様式の Excel）で受け取る（詳細設計書 G29_tanka.md） |
| `tanka_edit.php` | G-29 業務の振り返り: 見る・書く・提出する・コメントする（詳細設計書 G29_tanka.md） |
| `tanka_fields.php` | G-29 業務の振り返り: 項目マスタ（詳細設計書 G29_tanka.md §4） |
| `tanka_list.php` | G-29 業務の振り返り: 一覧（詳細設計書 G29_tanka.md） |
| `user_theme_css.php` | 自分の色の CSS（G-16 §4.6）。ログインしている人の色の決まりを返す。ほかの人の色は返さない。 |

## app/templates

出力する様式（xlsx）の元

| ファイル | 何をするものか |
|---|---|
| `competency_criteria.xlsx` | 様式の元（Excel） |
| `expense_sheet.xlsx` | 様式の元（Excel） |
| `goal_general.xlsx` | 様式の元（Excel） |
| `goal_leader.xlsx` | 様式の元（Excel） |
| `goal_manager.xlsx` | 様式の元（Excel） |
| `tanka_request.xlsx` | 様式の元（Excel） |

## app/views

画面の HTML（app/pages から render() で使う）

| ファイル | 何をするものか |
|---|---|
| `account.php` | 画面の HTML（`app/pages/account.php`。G-16 アカウント設定（詳細設計書 G16_account.md）） |
| `account_check.php` | 画面の HTML（`app/pages/account_check.php`。G-16 §4.7 管理のアカウントの点検（ふだんのアカウントで開く。K-080）） |
| `admin_db_maint.php` | 画面の HTML（`app/pages/admin_db_maint.php`。G-28 §10 DB の保守（ライトプラン。K-084）と、補佐（開発担当）の保守の承認（K-079 の第 2 段・K-091）） |
| `admin_errors.php` | 画面の HTML（`app/pages/admin_errors.php`。G-28 エラーの記録（K-079 の第 1 段）。システム管理者と補佐（開発担当）だけ。スマホ・タブレットでも見られる（CSV は PC から）） |
| `admin_faq_logs.php` | 画面の HTML（`app/pages/admin_faq_logs.php`。よくある質問の記録（G-25 §2.7）。チャットで聞かれた質問と返した答えを見て、よくある質問の改善に使う。） |
| `admin_field_edit.php` | 画面の HTML（`app/pages/admin_field_edit.php`。G-12 項目マスタ: 項目の作成・編集・プレビュー（詳細設計書 G12_fields.md §5・§6）） |
| `admin_field_options.php` | 画面の HTML（`app/pages/admin_field_options.php`。G-12 項目マスタ: 共通の選択式の項目の、課ごとの選択肢（詳細設計書 G12_fields.md §6.5）） |
| `admin_field_preview.php` | 画面の HTML（`app/pages/admin_field_edit.php`。G-12 項目マスタ: 項目の作成・編集・プレビュー（詳細設計書 G12_fields.md §5・§6）） |
| `admin_fields.php` | 画面の HTML（`app/pages/admin_fields.php`。G-12 項目マスタ: 一覧・並べ替え・有効/無効（詳細設計書 G12_fields.md）） |
| `admin_home.php` | 画面の HTML（`app/pages/admin_home.php`。G-21 管理のトップ（詳細設計書 G21_admin_home.md）） |
| `admin_logs.php` | 画面の HTML（`app/pages/admin_logs.php`。G-15 記録の閲覧（詳細設計書 G15_logs.md）。CSV 出力は G-10 と同じ形式。） |
| `admin_messages.php` | 画面の HTML（`app/pages/admin_messages.php`。G-17 メッセージ（詳細設計書 G17_messages.md）） |
| `admin_notices.php` | 画面の HTML（`app/pages/admin_notices.php`。G-24 更新のお知らせ（便利機能 A）。管理者・補佐が書き、表示の期間の間、全員のホームに出す。） |
| `admin_org.php` | 画面の HTML（`app/pages/admin_org.php`。G-14 組織・ユーザーの管理: 課・確認者・注意の言葉（詳細設計書 G14_org_users.md）） |
| `admin_projects.php` | 画面の HTML（`app/pages/admin_projects.php`。G-13 案件の管理（詳細設計書 G13_projects.md）） |
| `admin_security.php` | 画面の HTML（`app/pages/admin_security.php`。G-14 §6.11 アカウントの凍結・全員の総入れ替え（システム管理者・補佐（開発担当）だけ。K-075）） |
| `admin_sessions.php` | 画面の HTML（`app/pages/admin_sessions.php`。G-28 §11 アクセス中の利用者（K-093）。システム管理者と補佐の全員） |
| `admin_system.php` | 画面の HTML（`app/pages/admin_system.php`。G-28 システムの状態（K-079 の第 1 段）。システム管理者と補佐（開発担当）だけ。スマホ・タブレットでも見られる） |
| `admin_trash.php` | 画面の HTML（`app/pages/admin_trash.php`。G-15 削除データ: 削除した報告・コメント・臨時の調査を戻す（詳細設計書 G15_logs.md §6.2）） |
| `admin_user_edit.php` | 画面の HTML（`app/pages/admin_user_edit.php`。G-14 ユーザーの追加・編集（詳細設計書 G14_org_users.md）） |
| `comment_list.php` | 画面の HTML（`app/pages/comment_list.php`。G-18 コメントの一覧（詳細設計書 G18_comments.md）） |
| `comment_templates.php` | 画面の HTML（`app/pages/comment_templates.php`。G-19 コメントの定型文（詳細設計書 G19_comment_templates.md）） |
| `conduct.php` | 画面の HTML（`app/pages/conduct.php`。困った書き込みの知らせ（共通編 §16・K-083 の第 2 段）） |
| `department_manage.php` | 画面の HTML（`app/pages/department_manage.php`。G-23 課の管理（課長が自分の課を管理する。詳細設計書 G23_department_manage.md。K-042）） |
| `error.php` | 画面の部品（layout などから読む） |
| `expense_edit.php` | 画面の HTML（`app/pages/expense_edit.php`。G-26 通勤定期代の精算: 精算書を作る・直す・消す（通勤定期だけを受け付ける）（詳細設計書 G26_expenses.md）） |
| `expense_list.php` | 画面の HTML（`app/pages/expense_list.php`。G-26 通勤定期代の精算: 自分の精算書の一覧（詳細設計書 G26_expenses.md）） |
| `export_index.php` | 画面の HTML（`app/pages/export.php`。G-10 出力（詳細設計書 G10_export.md）） |
| `export_print.php` | 画面の HTML（`app/pages/export.php`・`app/pages/survey_result.php`。G-10 出力（詳細設計書 G10_export.md）） |
| `faq.php` | 画面の HTML（`app/pages/faq.php`。G-25 よくある質問（便利機能 J）。全員が見られる。管理者・補佐が質問と答えを書く。） |
| `goal_criteria.php` | 画面の HTML（`app/pages/goal_criteria.php`。G-27 目標管理: コンピテンシー評価基準を見る（詳細設計書 G27_goals.md §3.5）） |
| `goal_edit.php` | 画面の HTML（`app/pages/goal_edit.php`。G-27 目標管理: シートを見る・書く・評価する・コメントする・面談を記録する（詳細設計書 G27_goals.md）） |
| `goal_list.php` | 画面の HTML（`app/pages/goal_list.php`。G-27 目標管理: 一覧（詳細設計書 G27_goals.md）） |
| `home.php` | 画面の HTML（`app/pages/home.php`。G-03 ホーム（詳細設計書 G03_home.md）） |
| `layout.php` | 画面の部品（layout などから読む） |
| `login.php` | 画面の HTML（`app/pages/login.php`。G-01 ログイン（詳細設計書 G01_login.md）） |
| `password_reset.php` | 画面の HTML（`app/pages/password_reset.php`。G-02 パスワードの再設定（詳細設計書 G02_password_reset.md）） |
| `report_edit.php` | 画面の部品（layout などから読む） |
| `report_mine.php` | 画面の HTML（`app/pages/report_mine.php`。G-06 自分の報告一覧（詳細設計書 G06_my_reports.md）。本文は出さない。） |
| `report_view.php` | 画面の HTML（`app/pages/report_view.php`。G-05 報告の詳細（詳細設計書 G05_report_detail.md）） |
| `search.php` | 画面の HTML（`app/pages/search.php`。G-20 報告の検索（詳細設計書 G20_search.md）） |
| `status_compare.php` | 画面の HTML（`app/pages/status_compare.php`。G-09 横並び表示・状況のまとめ（詳細設計書 G09_compare.md）） |
| `status_index.php` | 画面の HTML（`app/pages/status_index.php`。G-08 提出状況（詳細設計書 G08_status.md）。中身は出さない。） |
| `support_request_list.php` | 画面の HTML（`app/pages/support_request_list.php`。G-22 要望・依頼の一覧と、新しく出す（詳細設計書 G22_support_requests.md §6.1・§6.2）） |
| `support_request_view.php` | 画面の HTML（`app/pages/support_request_view.php`。G-22 要望・依頼の詳細とやり取り（詳細設計書 G22_support_requests.md §6.3〜§6.5）） |
| `survey_all_departments_tally.php` | 全課共通の調査の集計（G-11 の結果と G-10 の印刷で共通。K-066）。include で使う部品（render() では使わない） |
| `survey_answer.php` | 画面の HTML（`app/pages/survey_answer.php`。G-07 臨時の調査への回答（詳細設計書 G07_survey_answer.md）） |
| `survey_edit.php` | 画面の HTML（`app/pages/survey_edit.php`。G-11 臨時の調査の作成・編集・公開・締め切り・複製・削除（詳細設計書 G11_survey_manage.md）） |
| `survey_manage.php` | 画面の HTML（`app/pages/survey_manage.php`。G-11 臨時の調査の管理: 一覧（詳細設計書 G11_survey_manage.md）） |
| `survey_result.php` | 画面の HTML（`app/pages/survey_result.php`。G-11 臨時の調査の結果（回答の一覧・集計）） |
| `survey_result_all.php` | G-11 全課共通の臨時の調査の結果（K-066）: 全課の集計と課ごとのまとめ。個人の回答・未回答者の名前は出さない |
| `survey_results.php` | G-11 調査の結果（一覧）。部長以上・依頼元の担当が見る全課共通の調査（K-067） |
| `tanka_edit.php` | 画面の HTML（`app/pages/tanka_edit.php`。G-29 業務の振り返り: 見る・書く・提出する・コメントする（詳細設計書 G29_tanka.md）） |
| `tanka_fields.php` | 画面の HTML（`app/pages/tanka_fields.php`。G-29 業務の振り返り: 項目マスタ（詳細設計書 G29_tanka.md §4）） |
| `tanka_list.php` | 画面の HTML（`app/pages/tanka_list.php`。G-29 業務の振り返り: 一覧（詳細設計書 G29_tanka.md）） |

## docs

文書（要件・設計・マニュアル・手順・作業の記録）

| ファイル | 何をするものか |
|---|---|
| `admin_manual.md` | 月次報告システム システム運用マニュアル（システム管理者・補佐向け） |
| `basic_design.md` | 基本設計書 |
| `file_map.md` | ファイルマップ |
| `manager_manual.md` | 月次報告システム 課長・課長代理・主任向けマニュアル |
| `operation_manual.md` | 月次報告システム 操作マニュアル |
| `org_revision.md` | 組織の改訂の手順 |
| `project_ledger.md` | 案件台帳（客先名・案件名と案件コードの対応） |
| `python_commands.md` | Python のコマンドの一覧 |
| `redesign_plan.md` | 月次報告システム 見直し計画（たたき台） |
| `requirements.md` | 月次報告システム 要件定義書 |
| `system_architecture.md` | システム構成図 |
| `verification_items.md` | 検証項目一覧 |
| `work_resume.md` | 作業再開ポイント（dev_ono_check8_3_tanka） |

## docs/detailed_design

詳細設計書（共通編・DB 編・画面ごと G-01〜）

| ファイル | 何をするものか |
|---|---|
| `00_common.md` | 詳細設計書 共通編 |
| `01_database.md` | 詳細設計書 DB 編 |
| `G01_login.md` | G-01 ログイン |
| `G02_password_reset.md` | G-02 パスワードの再設定 |
| `G03_home.md` | G-03 ホーム |
| `G04_report_edit.md` | G-04 報告の作成・編集 |
| `G05_report_detail.md` | G-05 報告の詳細 |
| `G06_my_reports.md` | G-06 自分の報告一覧 |
| `G07_survey_answer.md` | G-07 臨時の調査への回答 |
| `G08_status.md` | G-08 提出状況 |
| `G09_compare.md` | G-09 横並び表示・状況のまとめ |
| `G10_export.md` | G-10 出力 |
| `G11_survey_manage.md` | G-11 臨時の調査の管理 |
| `G12_fields.md` | G-12 項目マスタ |
| `G13_projects.md` | G-13 案件の管理 |
| `G14_org_users.md` | G-14 組織・ユーザーの管理 |
| `G15_logs.md` | G-15 記録の閲覧・削除データ |
| `G16_account.md` | G-16 アカウント設定 |
| `G17_messages.md` | G-17 メッセージ |
| `G18_comments.md` | G-18 コメントの一覧 |
| `G19_comment_templates.md` | G-19 コメントの定型文 |
| `G20_search.md` | G-20 検索 |
| `G21_admin_home.md` | G-21 管理のトップと管理画面の道しるべ |
| `G22_support_requests.md` | G-22 要望・依頼（課長・確認者・補佐 → システム管理者） |
| `G23_department_manage.md` | G-23 課の管理（課長） |
| `G24_update_notices.md` | G-24 更新のお知らせ（便利機能 A） |
| `G25_faq.md` | G-25 よくある質問（便利機能 J） |
| `G26_expenses.md` | G-26 通勤定期代の精算 |
| `G27_goals.md` | G-27 目標管理 |
| `G28_maintenance.md` | G-28 本番のデータの保守（調べる入口） |
| `G29_tanka.md` | G-29 業務の振り返り（単価改定申請書の材料） |
| `README.md` | 詳細設計書 |

## docs/manual

マニュアルの HTML（docs/*.md から mdview.py で作る）

| ファイル | 何をするものか |
|---|---|
| `admin_manual.html` | マニュアルの HTML（`docs/admin_manual.md` から mdview.py で作る） |
| `manager_manual.html` | マニュアルの HTML（`docs/manager_manual.md` から mdview.py で作る） |
| `operation_manual.html` | マニュアルの HTML（`docs/operation_manual.md` から mdview.py で作る） |

## public

公開する入口（本番は ~/www/<サイト>/）。中身は app/pages/ を読むだけ

| ファイル | 何をするものか |
|---|---|
| `.htaccess` | 公開側の設定（直接開かせないファイル・PHP の設定） |
| `_boot.php` | 公開側の入り口から app/ を探して読み込む。 |
| `account.php` | 入口 → `app/pages/account.php`（G-16 アカウント設定（詳細設計書 G16_account.md）） |
| `account_check.php` | 入口 → `app/pages/account_check.php`（G-16 §4.7 管理のアカウントの点検（ふだんのアカウントで開く。K-080）） |
| `conduct.php` | 入口 → `app/pages/conduct.php`（困った書き込みの知らせ（共通編 §16・K-083 の第 2 段）） |
| `faq.php` | 入口 → `app/pages/faq.php`（G-25 よくある質問（便利機能 J）。全員が見られる。管理者・補佐が質問と答えを書く。） |
| `health.php` | 稼働の確認（詳細設計書 共通編 §14）。ok / ng だけを返す。 |
| `index.php` | 入口 → `app/pages/home.php`（G-03 ホーム（詳細設計書 G03_home.md）） |
| `login.php` | 入口 → `app/pages/login.php`（G-01 ログイン（詳細設計書 G01_login.md）） |
| `logout.php` | 入口 → `app/pages/logout.php`（ログアウト（POST のみ。端末の記憶は残す）） |
| `password_reset.php` | 入口 → `app/pages/password_reset.php`（G-02 パスワードの再設定（詳細設計書 G02_password_reset.md）） |
| `session_check.php` | 入口 → `app/pages/session_check.php`（ログインの状態の確認（詳細設計書 共通編 §11.3.1）） |

## public/admin

| ファイル | 何をするものか |
|---|---|
| `comment_templates.php` | 入口 → `app/pages/comment_templates.php`（G-19 コメントの定型文（詳細設計書 G19_comment_templates.md）） |
| `db_maint.php` | 入口 → `app/pages/admin_db_maint.php`（G-28 §10 DB の保守（ライトプラン。K-084）と、補佐（開発担当）の保守の承認（K-079 の第 2 段・K-091）） |
| `db_maint_deputy.php` | 入口 → `app/pages/admin_db_maint.php`（G-28 §10 DB の保守（ライトプラン。K-084）と、補佐（開発担当）の保守の承認（K-079 の第 2 段・K-091）） |
| `db_maint_lead.php` | 入口 → `app/pages/admin_db_maint.php`（G-28 §10 DB の保守（ライトプラン。K-084）と、補佐（開発担当）の保守の承認（K-079 の第 2 段・K-091）） |
| `department.php` | 入口 → `app/pages/department_manage.php`（G-23 課の管理（課長が自分の課を管理する。詳細設計書 G23_department_manage.md。K-042）） |
| `errors.php` | 入口 → `app/pages/admin_errors.php`（G-28 エラーの記録（K-079 の第 1 段）。システム管理者と補佐（開発担当）だけ。スマホ・タブレットでも見られる（CSV は PC から）） |
| `faq_logs.php` | 入口 → `app/pages/admin_faq_logs.php`（よくある質問の記録（G-25 §2.7）。チャットで聞かれた質問と返した答えを見て、よくある質問の改善に使う。） |
| `field_edit.php` | 入口 → `app/pages/admin_field_edit.php`（G-12 項目マスタ: 項目の作成・編集・プレビュー（詳細設計書 G12_fields.md §5・§6）） |
| `field_options.php` | 入口 → `app/pages/admin_field_options.php`（G-12 項目マスタ: 共通の選択式の項目の、課ごとの選択肢（詳細設計書 G12_fields.md §6.5）） |
| `fields.php` | 入口 → `app/pages/admin_fields.php`（G-12 項目マスタ: 一覧・並べ替え・有効/無効（詳細設計書 G12_fields.md）） |
| `index.php` | 入口 → `app/pages/admin_home.php`（G-21 管理のトップ（詳細設計書 G21_admin_home.md）） |
| `logs.php` | 入口 → `app/pages/admin_logs.php`（G-15 記録の閲覧（詳細設計書 G15_logs.md）。CSV 出力は G-10 と同じ形式。） |
| `messages.php` | 入口 → `app/pages/admin_messages.php`（G-17 メッセージ（詳細設計書 G17_messages.md）） |
| `notices.php` | 入口 → `app/pages/admin_notices.php`（G-24 更新のお知らせ（便利機能 A）。管理者・補佐が書き、表示の期間の間、全員のホームに出す。） |
| `org.php` | 入口 → `app/pages/admin_org.php`（G-14 組織・ユーザーの管理: 課・確認者・注意の言葉（詳細設計書 G14_org_users.md）） |
| `projects.php` | 入口 → `app/pages/admin_projects.php`（G-13 案件の管理（詳細設計書 G13_projects.md）） |
| `security.php` | 入口 → `app/pages/admin_security.php`（G-14 §6.11 アカウントの凍結・全員の総入れ替え（システム管理者・補佐（開発担当）だけ。K-075）） |
| `sessions.php` | 入口 → `app/pages/admin_sessions.php`（G-28 §11 アクセス中の利用者（K-093）。システム管理者と補佐の全員） |
| `system.php` | 入口 → `app/pages/admin_system.php`（G-28 システムの状態（K-079 の第 1 段）。システム管理者と補佐（開発担当）だけ。スマホ・タブレットでも見られる） |
| `trash.php` | 入口 → `app/pages/admin_trash.php`（G-15 削除データ: 削除した報告・コメント・臨時の調査を戻す（詳細設計書 G15_logs.md §6.2）） |
| `user_edit.php` | 入口 → `app/pages/admin_user_edit.php`（G-14 ユーザーの追加・編集（詳細設計書 G14_org_users.md）） |

## public/css

| ファイル | 何をするものか |
|---|---|
| `app.css` | 全画面の見た目（テーマ・スマートフォンの配置・メニュー・カード） |
| `user_theme.php` | 入口 → `app/pages/user_theme_css.php`（自分の色の CSS（G-16 §4.6）。ログインしている人の色の決まりを返す。ほかの人の色は返さない。） |

## public/expenses

| ファイル | 何をするものか |
|---|---|
| `download.php` | 入口 → `app/pages/expense_download.php`（G-26 通勤定期代の精算: 精算書を、元の様式の Excel（.xlsx）で受け取る（詳細設計書 G26_expenses.md）） |
| `edit.php` | 入口 → `app/pages/expense_edit.php`（G-26 通勤定期代の精算: 精算書を作る・直す・消す（通勤定期だけを受け付ける）（詳細設計書 G26_expenses.md）） |
| `index.php` | 入口 → `app/pages/expense_list.php`（G-26 通勤定期代の精算: 自分の精算書の一覧（詳細設計書 G26_expenses.md）） |

## public/export

| ファイル | 何をするものか |
|---|---|
| `index.php` | 入口 → `app/pages/export.php`（G-10 出力（詳細設計書 G10_export.md）） |

## public/goals

| ファイル | 何をするものか |
|---|---|
| `criteria.php` | 入口 → `app/pages/goal_criteria.php`（G-27 目標管理: コンピテンシー評価基準を見る（詳細設計書 G27_goals.md §3.5）） |
| `download.php` | 入口 → `app/pages/goal_download.php`（G-27 目標管理: シートを、会社の様式の Excel（.xlsx）で受け取る（詳細設計書 G27_goals.md）） |
| `download_all.php` | 入口 → `app/pages/goal_download_all.php`（G-27 目標管理: 課長が、課の人のその年度のシートをまとめて受け取る（zip。詳細設計書 G27_goals.md）） |
| `edit.php` | 入口 → `app/pages/goal_edit.php`（G-27 目標管理: シートを見る・書く・評価する・コメントする・面談を記録する（詳細設計書 G27_goals.md）） |
| `index.php` | 入口 → `app/pages/goal_list.php`（G-27 目標管理: 一覧（詳細設計書 G27_goals.md）） |

## public/js

| ファイル | 何をするものか |
|---|---|
| `app.js` | 画面の動き（自動保存・確認の表示・二重送信の防止・表示の条件・チャット・メニューの折り畳み） |

## public/reflection

| ファイル | 何をするものか |
|---|---|
| `download.php` | 入口 → `app/pages/tanka_download.php`（G-29 業務の振り返り: 単価改定申請書（会社の様式の Excel）で受け取る（詳細設計書 G29_tanka.md）） |
| `edit.php` | 入口 → `app/pages/tanka_edit.php`（G-29 業務の振り返り: 見る・書く・提出する・コメントする（詳細設計書 G29_tanka.md）） |
| `fields.php` | 入口 → `app/pages/tanka_fields.php`（G-29 業務の振り返り: 項目マスタ（詳細設計書 G29_tanka.md §4）） |
| `index.php` | 入口 → `app/pages/tanka_list.php`（G-29 業務の振り返り: 一覧（詳細設計書 G29_tanka.md）） |

## public/reports

| ファイル | 何をするものか |
|---|---|
| `act.php` | 入口 → `app/pages/report_act.php`（G-05 報告の詳細: コメント・返信・解決・削除、チェック、確認完了（詳細設計書 G05_report_detail.md §6）） |
| `comments.php` | 入口 → `app/pages/comment_list.php`（G-18 コメントの一覧（詳細設計書 G18_comments.md）） |
| `edit.php` | 入口 → `app/pages/report_edit.php`（G-04 報告の作成・編集: 画面（詳細設計書 G04_report_edit.md）） |
| `mine.php` | 入口 → `app/pages/report_mine.php`（G-06 自分の報告一覧（詳細設計書 G06_my_reports.md）。本文は出さない。） |
| `save.php` | 入口 → `app/pages/report_save.php`（G-04 報告の作成・編集: 保存・提出・取り下げ・削除・自動保存（詳細設計書 G04_report_edit.md §6）） |
| `search.php` | 入口 → `app/pages/search.php`（G-20 報告の検索（詳細設計書 G20_search.md）） |
| `view.php` | 入口 → `app/pages/report_view.php`（G-05 報告の詳細（詳細設計書 G05_report_detail.md）） |

## public/requests

| ファイル | 何をするものか |
|---|---|
| `index.php` | 入口 → `app/pages/support_request_list.php`（G-22 要望・依頼の一覧と、新しく出す（詳細設計書 G22_support_requests.md §6.1・§6.2）） |
| `view.php` | 入口 → `app/pages/support_request_view.php`（G-22 要望・依頼の詳細とやり取り（詳細設計書 G22_support_requests.md §6.3〜§6.5）） |

## public/status

| ファイル | 何をするものか |
|---|---|
| `compare.php` | 入口 → `app/pages/status_compare.php`（G-09 横並び表示・状況のまとめ（詳細設計書 G09_compare.md）） |
| `index.php` | 入口 → `app/pages/status_index.php`（G-08 提出状況（詳細設計書 G08_status.md）。中身は出さない。） |

## public/surveys

| ファイル | 何をするものか |
|---|---|
| `answer.php` | 入口 → `app/pages/survey_answer.php`（G-07 臨時の調査への回答（詳細設計書 G07_survey_answer.md）） |
| `manage.php` | 入口 → `app/pages/survey_manage.php`（G-11 臨時の調査の管理: 一覧（詳細設計書 G11_survey_manage.md）） |
| `result.php` | 入口 → `app/pages/survey_result.php`（G-11 臨時の調査の結果（回答の一覧・集計）） |
| `results.php` | 入口 → `app/pages/survey_results.php`（G-11 調査の結果（一覧）: 部長以上・依頼元の担当が、結果を見られる全課共通の調査を選ぶ（K-067）） |
| `survey_edit.php` | 入口 → `app/pages/survey_edit.php`（G-11 臨時の調査の作成・編集・公開・締め切り・複製・削除（詳細設計書 G11_survey_manage.md）） |

## tools/2fa

開発・検証のアカウントの 2 段階認証のコードを出す（開発・検証の環境だけ）

| ファイル | 何をするものか |
|---|---|
| `admin01.bat` | 2FA code for: admin01 |
| `admin01.sh` | 2FA code for: admin01 |
| `all.bat` | 2FA code for: all users |
| `all.sh` | 2FA code for: all users |
| `all_ps.bat` | 2FA code for: all users (PowerShell version, no Python needed). Refreshes every 30 seconds. |
| `dairi_a.bat` | 2FA code for: dairi_a |
| `dairi_a.sh` | 2FA code for: dairi_a |
| `dev_code.ps1` | ローカル検証環境のテスト用利用者のログイン情報と、今の 2 段階認証のコード（6 桁）を表示する。 |
| `hosa01.bat` | 2FA code for: hosa01 |
| `hosa01.sh` | 2FA code for: hosa01 |
| `hosa02.bat` | 2FA code for: hosa02 |
| `hosa02.sh` | 2FA code for: hosa02 |
| `ippan_a1.bat` | 2FA code for: ippan_a1 |
| `ippan_a1.sh` | 2FA code for: ippan_a1 |
| `ippan_a2.bat` | 2FA code for: ippan_a2 |
| `ippan_a2.sh` | 2FA code for: ippan_a2 |
| `ippan_b1.bat` | 2FA code for: ippan_b1 |
| `ippan_b1.sh` | 2FA code for: ippan_b1 |
| `kacho_a.bat` | 2FA code for: kacho_a |
| `kacho_a.sh` | 2FA code for: kacho_a |
| `kacho_b.bat` | 2FA code for: kacho_b |
| `kacho_b.sh` | 2FA code for: kacho_b |
| `leader_a.bat` | 2FA code for: leader_a |
| `leader_a.sh` | 2FA code for: leader_a |

## tools/deploy

反映の一式を作る・確かめる道具

| ファイル | 何をするものか |
|---|---|
| `build_diff_package.py` | 公開済みのサイトに、前の版からの差分だけを上げる一式を作る（DB・暗号の鍵・アカウントはそのまま残す）。 |
| `build_local_kit.py` | ほかの人に渡すローカル検証環境の一式を作る（本番には使わない）。 |
| `build_package.py` | 本番（さくらのレンタルサーバー）への反映用の一式を作る。 |
| `check_prod.py` | 反映したあとの外からの確認（画面を見るだけ。ログイン・データの変更はしない）。 |
| `migration_check.php` | migrate.php の前後で、もとからある表・列の中身が変わっていないかを突き合わせる（コマンドラインで実行） |
| `rehearse_diff.py` | 差分の一式（build_diff_package.py が作るもの）を、公開済みのサイトに上げる手順を手元でなぞって確かめる（リハーサル）。 |

## tools/lib

何度も使う道具（文書・マニュアル・検証環境・メッセージの一覧 など）

| ファイル | 何をするものか |
|---|---|
| `build_verify_env.py` | 検証環境（開発環境とは別の、手元で画面を試す環境）を作り直す。本番には使わない。 |
| `clean_outputs.py` | 検証の出力と、作った一式の古いものを消す（リポジトリに入らない、作り直せるものだけ）。 |
| `db_maint.php` | ライトプラン（SSH なし）での DB の保守: システム管理者の端末の道具（K-084。G-28 §10） |
| `doc_maps.py` | ファイルマップ（docs/file_map.md）と、Python のコマンドの一覧（docs/python_commands.md）を作る道具。 |
| `faq_check.php` | よくある質問（G-25）の答え方を確かめる道具（ローカル検証環境専用）。 |
| `goal_criteria_gen.py` | コンピテンシー評価基準（app/templates/competency_criteria.xlsx）を、画面に出す表にして app/lib/goal_criteria.php に書き出す道具。 |
| `goal_template_gen.py` | 目標管理評価シートの様式（app/templates/goal_*.xlsx）から、G-27 目標管理が使う定数を作る道具。 |
| `manual_capture.py` | 操作マニュアルの画面を撮る道具（ローカル検証環境専用）。 |
| `md_check.py` | MD の文書と実装の食い違いを、機械で分かる範囲で探す（読むだけ。何も変えない）。 |
| `mdview.py` | mdview: Markdown を HTML にしてブラウザーで見る道具（docs/ の設計書・マニュアルを読むため）。 |
| `msg_catalog.py` | メッセージ（画面に出す文言）の一覧を作る・確かめる道具（詳細設計書 G17_messages.md）。 |
| `php_version_check.py` | PHP のバージョンを調べ、新しい版があるか・ダウンロード（入れ替え）したほうがよいかを出す。取ってくると答えたら適用までする。 |
| `project_ledger.py` | 案件台帳: 案件コードと、システムに入れない案件の情報（客先名・案件名・期間）を、手元で管理する道具。 |
| `ui_watch.py` | 画面の自動操作を、ブラウザーを表示して見学する道具（ローカル検証環境専用）。 |
| `verify_view.py` | verify_view: 自動検証（tools/test/verify_all.py）の経過と結果を見る道具。 |

## tools/test

自動の確かめ（verify_all.py から流す）と、そのテストデータ

| ファイル | 何をするものか |
|---|---|
| `branch_coverage.py` | 自動検証が通っていない分岐を出す（未検証を NG にする）。 |
| `cdp.py` | Chrome / Edge を操作する最小限の部品（Chrome DevTools Protocol）。 |
| `check_action_coverage.py` | 画面の操作が、自動検証に入っているかを確かめる（検証の入れ忘れを NG にする）。 |
| `check_db_secrets.py` | DB に秘密の値・平文の自由記述が残っていないかを確かめる（読み取り専用）。 |
| `check_faq_wording.php` | 標準のよくある質問と分野の名前に、見直す前の言い方が残っていないか（G-25 §2.4） |
| `check_libs.php` | ライブラリの関数の確かめ（誤り・異常系）。使い捨ての DB と鍵を一時フォルダーに作る |
| `check_menu_logout.py` | メニューの「ログアウト」が、いろいろな画面の大きさで押せるかを確かめる（ローカル検証環境専用）。 |
| `check_office.py` | 出力（G-10）の xlsx と CSV を、表計算のソフトで実際に開いて確かめる（ローカル検証環境専用。Windows の Excel を使う）。 |
| `check_outputs.py` | 出力の一斉チェック（検証環境向け）。動いているサーバーに対して、出力をすべて取り出して確かめる。 |
| `check_regex_anchors.py` | 正規表現の入力の確かめが、文字列全体の先頭・末尾（\A・\z）で書かれているかを確かめる（詳細設計書 共通編）。 |
| `check_retention.php` | 保管期限による削除の確認（使い捨ての DB で行う） |
| `check_static_security.php` | 静的な安全点検。コードを動かさずに読んで、SQL インジェクション・XSS などのおそれがある書き方を洗い出す |
| `check_superglobals.py` | スーパーグローバル変数を、型を確かめずに文字列・数にしていないか。 |
| `check_units.php` | 画面を通さずに確かめる決まり（関数の出力）。サーバー・DB は使わない |
| `coverage_exceptions.tsv` | 通せない分岐（ファイル<TAB>コードの中身<TAB>理由）。branch_coverage.py が引いて件数を出す（K-075・work_resume §8）。 |
| `coverage_instrument.php` | 分岐の計測（branch_coverage.py）: 写しの PHP・JavaScript の分岐に印を入れる |
| `dev_code.py` | ローカル検証環境のテスト用利用者のログイン情報と、今の 2 段階認証のコードを表示する。 |
| `dev_seed.php` | ローカル検証環境のテストデータを作り直す（本番では使わない） |
| `export_faq_chat_log.php` | よくある質問のチャットの記録（G-25 §2.7）を、読める形の CSV に書き出す（ローカル検証環境専用） |
| `faq_combo_cases.txt` | よくある質問（G-25）のチャットの組み合わせ入力検証の部品（tools/test/faq_combo_check.php が読む） |
| `faq_combo_check.php` | よくある質問（G-25）のチャットの組み合わせ入力検証。 |
| `faq_derived_check.php` | よくある質問（G-25）のチャットの派生入力検証。 |
| `faq_input_cases.tsv` | よくある質問（G-25）のチャットの自動入力検証の入力（tools/test/faq_input_check.php が読む） |
| `faq_input_check.php` | よくある質問（G-25）のチャットの自動入力検証。 |
| `lib_http.py` | 検証の道具の共通部品（Python 3.8 以上の標準ライブラリだけ）。 |
| `org_seed.php` | ローカル検証環境に、組織図（png/組織図全体.png）どおりの課と人を足す（本番では使わない。検証環境だけ） |
| `php_compat_check.py` | 新しい PHP（8.4・8.5・8.6 など）で、このシステムのコードが動くかを調べる。Windows・Linux 共通。 |
| `screen_gallery.py` | 画面の目視確認の道具（ローカル検証環境専用）。 |
| `seed_helpers.php` | ローカル検証環境のテストデータを作る道具の共通の部品（trial_seed.php・org_seed.php が使う。本番では使わない） |
| `smoke_actions.py` | 検証に入っていなかった操作の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_additions.py` | あとから足した機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_admin_check.py` | 管理のアカウントの点検（K-080。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_auth.py` | ログイン・2 段階認証・アカウント設定の確認（ローカル検証環境専用）。 |
| `smoke_cli.py` | コマンド（app/bin/）の確認。使い捨ての DB で動かす（--db）。サーバーは使わない。 |
| `smoke_codes_issue.py` | 予備のコードの発行（G-14。補佐（開発担当）だけ）を、ほかの人が使えないことの確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_concurrent.py` | 兼務（G-23・G-14 §6.8）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_conduct.py` | 人から人への文の困った書き込みを止める（K-083。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_conveniences.py` | 便利機能 A〜J の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_copy.py` | 過去の報告から写す機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。G-04 §4.4。 |
| `smoke_db_maint.py` | ライトプラン（SSH なし）での DB の保守（G-28 §10・K-084。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_deputy.py` | システム管理者補佐の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。K-043 |
| `smoke_edges.py` | 設計書で「自動の検証でまだ試していないもの」とされていた項目の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_expenses.py` | G-26 通勤定期代の精算の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_faq_csv.py` | よくある質問の CSV（G-25 §2.19。K-076）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_features.py` | 便利機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_fields.py` | 項目マスタ（G-12）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_fixes.py` | 課題の対応の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_get_arrays.py` | GET の項目に配列を送っても 500 にしないの確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_goals.py` | G-27 目標管理の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_inputs.py` | すべての入力欄の種類と、通っていなかった通常の機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_key_rotation.py` | 暗号化の鍵の入れ替え（app/bin/rotate_key.php。共通編 §8.2.1。ローカル検証環境専用）。 |
| `smoke_limits.py` | 時間切れ・同時の保存・上限・壊れたデータ・Web から呼ばれたコマンドの確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_maintenance.py` | 本番のデータの保守 第 1 段: 調べる入口（G-28・K-079。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_messages.py` | メッセージ（G-17）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_more.py` | 段階 2・3 の機能の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_org.py` | 組織まわりの確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_project_ledger.py` | 案件台帳の道具（tools/lib/project_ledger.py）と、G-13 の案件の一覧の CSV 出力の確認（ローカル検証環境専用）。 |
| `smoke_rank_view.py` | 役職の順位で報告を見る範囲の確認（K-085。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_refusals.py` | 断る処理の確認（誤った入力・無い番号・権限のない人・状態が合わない操作）。ローカル検証環境専用。dev_seed.php の直後に実行する。 |
| `smoke_reports.py` | 報告の流れの確認（ローカル検証環境専用。tools/test/dev_seed.php のデータが前提）。 |
| `smoke_requests.py` | 要望・依頼（G-22）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。K-044 |
| `smoke_rest.py` | 通っていなかった画面・状態の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_screens.py` | 設計書の「検証の観点」のうち、ほかの検証で確かめていなかった項目の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_security.py` | 予備のコードの確認・復旧コード・凍結と再初期化・全員の総入れ替え（K-075。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_session_site.py` | 同じサーバーの別のサイトのログイン（セッション）を流用できないこと（APP-123。ローカル検証環境専用）。 |
| `smoke_sessions.py` | アクセス中の利用者（G-28 §11・K-093。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_specialist.py` | 専門職（技師・担当課長・担当部長）の確認（K-074。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_surveys_all.py` | 全課共通の臨時の調査の確認（K-066。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_tanka.py` | 業務の振り返り（G-29。単価改定申請書の材料。dev_ono_check8_3_tanka の試作）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_theme.py` | 自分の色（G-16 §4.6。K-046）の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `smoke_viewpoints.py` | 設計書の「検証の観点」と確かめを 1 つずつ突き合わせて見つかった、残りの観点の確認（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `static_security_exceptions.tsv` | 静的な安全点検の例外（種類<TAB>ファイル<TAB>式<TAB>理由）。check_static_security.php が引く。 |
| `trial_seed.php` | ローカル検証環境に「お試し」の状態を足す（本番では使わない） |
| `ui_chat.py` | チャットの返し分け・通信の失敗・古いブラウザー向けの代わりの処理（画面。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `ui_check.py` | 画面の自動操作検証（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `ui_misc.py` | 画面の補助の残り（コピー・言葉の照合・項目の編集・1 問ずつ・部品が無いとき。ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `ui_session.py` | 自動保存・ログイン切れ・画面の中の送信の検証（ローカル検証環境専用。dev_seed.php の直後に実行する）。 |
| `verify_all.py` | 自動検証: 構文・互換性・秘密の確認と、すべての検証スクリプトをまとめて流し、記録を残す。 |


# 詳細設計書 DB 編

SQLite 3。テーブルは `app/lib/schema.php` の `schema_ensure()` で作る。コマンドラインで `php app/bin/migrate.php [--db=<DB>]` を実行する。

- 1 つのトランザクションで行い、何度流しても同じ結果になる（`CREATE TABLE IF NOT EXISTS` など）。
- `users` がなければ、既存の Web 版と同じ形で作る。`users` に足りない列は `PRAGMA table_info` で調べて足す。
- `migrate.php` は、暗号化の鍵のファイルがなければ作る（共通編 §8.2）。

テーブル名と列名は、依頼元の課長が開発中の項目マスタ（`feature/dynamic-report-fields`）の `report_fields`・`report_records`・`report_field_values`・`report_field_comments` に合わせ、列を足す形にする。

---

## 1. 共通の決まり

| 決まり | 内容 |
|---|---|
| 接続ごとの設定 | `PRAGMA foreign_keys = ON;` `PRAGMA busy_timeout = 5000;` `PRAGMA journal_mode = WAL;` |
| 日時 | `TEXT`、日本時間の `YYYY-MM-DD HH:MM:SS` |
| 日付・年月 | `YYYY-MM-DD`・`YYYY-MM` |
| 真偽 | `INTEGER` の 0／1 に `CHECK` を付ける |
| 削除 | `report_records`・`report_field_comments`・`adhoc_requests` は `deleted_at` を入れる（論理削除）。`trash_days` を過ぎたら物理削除する（§5） |
| 暗号化した列 | 名前の末尾を `_enc` にするか、`is_encrypted` の列を持つ。保存の形は共通編 §8.2 |
| 物理削除の禁止 | 項目と選択肢はトリガーで物理削除を禁止する（無効化で扱う） |

---

## 2. テーブルの一覧

| 区分 | テーブル | 内容 |
|---|---|---|
| 利用者 | `users` | 利用者 |
| | `user_backup_codes` | 2 段階認証の予備のコード |
| | `remembered_devices` | 記憶した端末 |
| 組織 | `departments` | 課 |
| | `department_reviewers` | 課の確認者と課長 |
| | `department_admins` | 課別項目を管理できる人 |
| 項目 | `report_fields` | 項目マスタ |
| | `report_field_options` | 選択肢 |
| | `department_field_options` | 共通の選択式の項目の、課ごとの選択肢（G-12 §6.5） |
| | `department_successions` | 組織の改訂で引き継いだ課（G-14 §6.6） |
| | `department_teams` | 課のライン（G-14 §6.7） |
| | `warning_words` | 客先名らしい言葉の一覧 |
| 案件 | `projects` | 案件コードと社内向けの呼び名（予約の案件「案件なし」を 1 つ持つ。G-13 §6.5） |
| 報告 | `report_records` | 月次報告 |
| | `report_record_fields` | 報告の作成時の項目の定義 |
| | `report_projects` | 報告の中の案件ブロック |
| | `report_field_values` | 項目ごとの値 |
| | `report_value_history` | 提出後の変更履歴 |
| | `report_status_history` | 状態の履歴 |
| 確認 | `report_reviews` | 確認者ごとのチェック |
| | `report_field_comments` | コメント |
| | `report_reminders` | 提出を促した記録（G-08 §6.3） |
| 臨時の調査 | `adhoc_requests` | 依頼 |
| | `adhoc_request_fields` | 質問 |
| | `adhoc_request_targets` | 対象 |
| | `adhoc_responses` | 回答（依頼×回答者） |
| | `adhoc_response_values` | 回答の値 |
| 仕組み | `request_keys` | 送信の番号 |
| | `access_logs` | 記録 |
| | `login_throttle` | 存在しない ID でのログインの失敗を、IP アドレスごとに数える |
| | `comment_templates` | コメントの定型文（課の。G-19） |
| | `personal_comment_templates` | コメントの定型文（自分だけの。G-19） |
| | `ui_messages` | 課長が変えた画面の文言（G-17） |
| | `app_state` | 仕組みの状態（名前と値。管理担当の課、メンテナンス中（`maintenance`）など） |
| | `error_events` | エラーの記録（お問い合わせ番号・画面・利用者・場所・呼び出しの経路。90 日で消す。G-28。K-079 の第 1 段） |
| | `db_maint_keys` | DB の保守の鍵（システム管理者の端末ごとの公開鍵。G-28 §10。K-084） |
| | `db_maint_exports` | DB の暗号化した写しの記録（表ごとの印・取り込んだ日時） |
| | `db_maint_events` | DB の保守で行ったこと（管理者・補佐のホームに 7 日出す） |
| | `db_maint_approvals` | 補佐（開発担当）の保守の承認（14 日。G-28 §10.8。K-091） |
| | `active_sessions` | アクセス中の利用者（ログインごとの最後の操作。G-28 §11。K-093） |
| | `forced_logouts` | 強制ログアウトの記録（本人のホームに 7 日。G-28 §11。K-093） |
| 要望・依頼 | `support_requests` | 課長・確認者からシステム管理者への要望・依頼（G-22。件名・本文は暗号化） |
| | `support_request_messages` | 要望・依頼のやり取り（返信・状態の変更。本文は暗号化） |
| | `support_reply_templates` | 要望・依頼の返信の定型文（便利機能 B） |
| 便利機能 | `update_notices` | 更新のお知らせ（G-24） |
| | `faq_entries` | よくある質問（G-25） |
| | `faq_chat_logs` | よくある質問のチャットの記録（G-25 §2.7。質問の文は暗号化。1 年で消す） |
（`faq_chat_logs.conversation_id`: 会話の番号。同じ人が 10 分以内に続けて入れた発言で同じ値。前の記録は空。G-25 §2.14）
| | `org_schedules` | 組織の改訂の予約（G-14 §6.10。取り込んだ CSV を持つ） |
| 目標管理 | `goal_sheets` | 目標管理評価シート（G-27。1 人 1 年度に 1 つ。中身は暗号化） |
| | `goal_sheet_comments` | 目標管理のコメント・返信（暗号化。直さない・消さない） |
| | `goal_sheet_meetings` | 目標管理の面談の記録（暗号化。直さない・消さない） |
| | `goal_sheet_history` | 目標管理の更新の履歴（だれが・いつ・何を。中身は入れない） |
| 業務の振り返り（`dev_ono_check8_3_tanka` だけ） | `tanka_fields` | 業務の振り返りの項目マスタ（G-29。共通項目は `department_id` が NULL。はじめからある欄（様式の「2．」）は `template_cell` に位置） |
| | `tanka_sheets` | 業務の振り返り（申請のたびに 1 つ。下書き・提出済み。中身は暗号化。単価は持たない） |
| | `tanka_sheet_comments` | 業務の振り返りのコメント（返事）・返信（暗号化。直さない・消さない） |
| | `tanka_sheet_history` | 業務の振り返りの更新の履歴（だれが・いつ・何を。中身は入れない） |
| 困った書き込み | `conduct_alerts` | 困った書き込みの知らせ（部長 → 人財管理者。共通編 §16。K-083） |
| | `conduct_votes` | 補佐たちの判定（許容・アウト。共通編 §16.5） |
| | `conduct_block_counts` | 止めた回数（日・場所・種類ごと。人は入れない） |
| | `report_comment_history` | 月次報告のコメントの、直す前の文（暗号化。G-05 §6） |
| 精算 | `expense_sheets` | 通勤定期代の精算書（G-26。本人だけが見る。中身はまとめて暗号化。記録・削除データ・保管期限の対象にしない） |
| 移行 | `legacy_reports`・`legacy_comments` | 移行前の `reports`・`comments` の名前を変えて残したもの（§6。`schema_ensure()` では作らない） |

---

## 3. テーブルの定義

### 3.1 利用者

```sql
-- 既存の users に列を足す（ALTER TABLE ADD COLUMN）。既存の列:
--   id, username（NOT NULL UNIQUE）, password_hash,
--   role_title（CHECK: '一般','主任','課長代理','課長','部長'）, manager_id, is_admin, created_at
-- username には login_id と同じ値を入れる（移行でメールアドレスを置き換える。新しく作る人も同じ）
ALTER TABLE users ADD COLUMN login_id         TEXT;              -- 社内の ID。一意の索引を別に作る
ALTER TABLE users ADD COLUMN display_name     TEXT NOT NULL DEFAULT '';
ALTER TABLE users ADD COLUMN department_id    INTEGER REFERENCES departments(id);
ALTER TABLE users ADD COLUMN totp_secret_enc  TEXT;              -- 2 段階認証の秘密の値（暗号化）
ALTER TABLE users ADD COLUMN totp_enabled_at  TEXT;              -- 設定が済んだ日時（NULL = 未設定）
ALTER TABLE users ADD COLUMN totp_last_step   INTEGER;           -- 最後に使った 2 段階認証の区間（同じコードの 2 回目を断る）
ALTER TABLE users ADD COLUMN session_version  INTEGER NOT NULL DEFAULT 1;
ALTER TABLE users ADD COLUMN failed_count     INTEGER NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN locked_until     TEXT;
ALTER TABLE users ADD COLUMN password_changed_at TEXT;
ALTER TABLE users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0 CHECK (must_change_password IN (0, 1));
ALTER TABLE users ADD COLUMN is_active        INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1));
ALTER TABLE users ADD COLUMN updated_at       TEXT;
ALTER TABLE users ADD COLUMN ui_theme         TEXT NOT NULL DEFAULT 'auto';   -- 画面のテーマ（G-16 §4.5）
-- department_reviewers にも後から列を足す: does_check INTEGER NOT NULL DEFAULT 1（チェックするか。K-039。課長は常に 1。G-23 §5）
ALTER TABLE users ADD COLUMN ui_custom_colors TEXT NOT NULL DEFAULT '';   -- 自分の色（G-16 §4.6。JSON: base・accent・background）
ALTER TABLE users ADD COLUMN is_admin_deputy  INTEGER NOT NULL DEFAULT 0 CHECK (is_admin_deputy IN (0, 1));   -- システム管理者補佐（G-14 §6.9）
ALTER TABLE users ADD COLUMN is_executive INTEGER NOT NULL DEFAULT 0 CHECK (is_executive IN (0, 1));   -- 部長以上: すべての全課共通の調査の結果（集計だけ）を見られる（G-11 §10。G-14。K-067）
ALTER TABLE users ADD COLUMN specialist_title TEXT NOT NULL DEFAULT '' CHECK (specialist_title IN ('', '技師', '担当課長', '担当部長'));   -- 専門職（G-14。K-074）。department_reviewers・department_admins に入れるとトリガーが RAISE(ABORT)、付けると役割の行を消す
ALTER TABLE users ADD COLUMN is_hr_manager INTEGER NOT NULL DEFAULT 0 CHECK (is_hr_manager IN (0, 1));   -- 人財管理者: 全課共通の調査を作り、結果（集計だけ）を見られる（G-11 §10。G-14。K-071）
ALTER TABLE users ADD COLUMN is_admin_deputy_lead INTEGER NOT NULL DEFAULT 0 CHECK (is_admin_deputy_lead IN (0, 1));   -- 補佐（開発担当）。補佐のうち有効な人で 1 名（G-14 §6.9。K-059。トリガー tr_users_admin_deputy_lead_*）
-- 補佐は有効な人で 3 名まで、管理者と兼ねない（トリガー tr_users_admin_deputy_insert・tr_users_admin_deputy_update が RAISE(ABORT)）
CREATE UNIQUE INDEX IF NOT EXISTS ux_users_login_id ON users (login_id);

CREATE TABLE IF NOT EXISTS user_backup_codes (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id    INTEGER NOT NULL REFERENCES users(id),
    code_hash  TEXT NOT NULL,          -- password_hash() の値
    used_at    TEXT,                   -- 最後に使った日時（予備のコードは何度でも使える。2026-11-26 から）
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS remembered_devices (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id      INTEGER NOT NULL REFERENCES users(id),
    token_hash   TEXT NOT NULL UNIQUE, -- Cookie の値の SHA-256
    label        TEXT NOT NULL DEFAULT '',  -- 「iPhone の Safari」など（User-Agent から作る大まかな名前）
    expires_at   TEXT NOT NULL,
    last_used_at TEXT,
    created_at   TEXT NOT NULL
);
```

- `login_id` は英小文字・数字・`.`・`_`・`-` の 3〜32 文字で、先頭は英小文字か数字（`\A[a-z0-9][a-z0-9._-]{2,31}\z`）。入力は前後の空白を除き、小文字にそろえる。
- `role_title`（役職）は表示だけに使う。権限には使わない。
- `manager_id` は移行のあとは使わない（確認者は課ごとに設定する）。

### 3.2 組織

```sql
CREATE TABLE IF NOT EXISTS departments (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    name       TEXT NOT NULL UNIQUE,
    sort_order INTEGER NOT NULL DEFAULT 0,
    close_day  INTEGER CHECK (close_day BETWEEN 1 AND 31),  -- 締め日（NULL = なし。31 は月末）
    is_active  INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    head_user_id INTEGER REFERENCES users(id)   -- この課の部長（困った書き込みの知らせの 1 段目。K-083。空なら人財管理者へ）
);

CREATE TABLE IF NOT EXISTS department_reviewers (
    department_id INTEGER NOT NULL REFERENCES departments(id),
    user_id       INTEGER NOT NULL REFERENCES users(id),
    is_final      INTEGER NOT NULL DEFAULT 0 CHECK (is_final IN (0, 1)),
    sort_order    INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (department_id, user_id)
);
-- 課長は 1 課に 1 人
CREATE UNIQUE INDEX IF NOT EXISTS ux_department_final ON department_reviewers (department_id) WHERE is_final = 1;

CREATE TABLE IF NOT EXISTS department_admins (
    department_id INTEGER NOT NULL REFERENCES departments(id),
    user_id       INTEGER NOT NULL REFERENCES users(id),
    PRIMARY KEY (department_id, user_id)
);
```

#### 組織とラインのつながり（ER 図）

ラインは G-14 §6.7、管理者・補佐のアカウントは K-096、本人のアカウントは K-080。

```mermaid
erDiagram
    departments ||--o{ department_teams : "ラインを持つ"
    departments ||--o{ users : "所属の課（department_id）"
    department_teams |o--o{ users : "今のライン（team_id）"
    departments ||--o{ department_reviewers : "課長・確認者"
    users ||--o{ department_reviewers : "役割"
    department_teams |o--o{ department_reviewers : "担当のライン（team_id）"
    departments ||--o{ department_admins : "項目管理者"
    users ||--o{ department_admins : "役割"
    departments ||--o{ department_successions : "引き継ぎ（前の課→新しい課）"
    users |o--o| users : "本人のアカウント（personal_user_id）"
    users ||--o{ report_records : "報告を出す"
    departments ||--o{ report_records : "出したときの課"
    report_records ||--o{ report_reviews : "チェック"
    users ||--o{ report_reviews : "チェックした確認者"

    departments {
        int id PK
        text name "課の名前"
        text review_scope "department（課全体）/ team（ラインごと）"
        int close_day "締め日"
        int is_active
    }
    department_teams {
        int id PK
        int department_id FK
        int line_no "課の中の番号（1, 2, …。変えない。組織の CSV で書く。K-097）"
        text name "表示名（例: 鈴木ライン。変えられる。重なっても DB では止めない）"
        int sort_order
        int is_active "削除はせず無効にする"
    }
    users {
        int id PK
        text login_id
        text display_name
        int department_id FK "所属の課"
        int team_id FK "今のライン"
        int is_admin "管理者（課・役割を持たない。K-096）"
        int is_admin_deputy "補佐（同上）"
        int is_admin_deputy_lead "補佐（開発担当）"
        int personal_user_id FK "管理用アカウントの本人のアカウント（K-080）"
    }
    department_reviewers {
        int department_id FK
        int user_id FK
        int is_final "1 なら課長"
        int team_id FK "担当のライン（NULL: 課全体の課では課の全員、ラインごとの課ではだれも見ない）"
        int does_check "チェックする／しない"
    }
    department_admins {
        int department_id FK
        int user_id FK
    }
    department_successions {
        int predecessor_department_id FK
        int successor_department_id FK
    }
    report_records {
        int id PK
        int user_id FK
        int department_id FK "ラインは持たない"
        text period
        text status
    }
    report_reviews {
        int report_id FK
        int user_id FK
        int checked_revision
    }
```

- ラインは課に属し、課長代理には属さない。課員と確認者は、それぞれ `team_id` でラインに結ばれる。
- 「ラインごと」の課で担当のラインが空の課長代理・主任は、だれの報告も見ない（担当のライン未定。K-090）。課長はラインに関係なく課の全員を見る。
- 報告・チェックはラインを持たない。誰が見られるかは、課員の**今の**ラインで決まる（ラインの履歴はない）。
- 組織の CSV は、ラインを**名前**で探す（無効のラインも名前が合えば有効に戻す）。
- 報告・チェックはラインを持たないので、ラインの変更は、過去の報告にも、その日から効く。

### 3.3 項目

```sql
CREATE TABLE IF NOT EXISTS report_fields (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    code            TEXT NOT NULL UNIQUE,     -- 英小文字で始まる英小文字・数字・_、3〜40 文字（^[a-z][a-z0-9_]{2,39}$）。作成後は変更不可
    label           TEXT NOT NULL,
    field_type      TEXT NOT NULL CHECK (field_type IN (
                        'single_text', 'multi_text', 'date', 'month', 'number',
                        'select', 'radio', 'checkbox', 'multi_check', 'table', 'project')),
                        -- project = 案件コードを選ぶ（案件ブロックに 1 つだけ）
    department_id   INTEGER REFERENCES departments(id),   -- NULL = 共通項目
    field_scope     TEXT NOT NULL DEFAULT 'report' CHECK (field_scope IN ('report', 'project')),
    confidentiality TEXT NOT NULL DEFAULT 'normal' CHECK (confidentiality IN ('normal', 'internal', 'restricted')),
    sort_order      INTEGER NOT NULL DEFAULT 0,
    is_active       INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    is_required     INTEGER NOT NULL DEFAULT 0 CHECK (is_required IN (0, 1)),
    help_text       TEXT NOT NULL DEFAULT '',
    placeholder     TEXT NOT NULL DEFAULT '',
    settings_json   TEXT NOT NULL DEFAULT '{}',  -- max_length, min, max, decimals, max_rows, columns（table の列の定義）, show_when（ほかの項目の値で表示を切り替える）
    carry_over      INTEGER NOT NULL DEFAULT 0 CHECK (carry_over IN (0, 1)),
    show_in_list    INTEGER NOT NULL DEFAULT 0 CHECK (show_in_list IN (0, 1)),
    is_searchable   INTEGER NOT NULL DEFAULT 0 CHECK (is_searchable IN (0, 1)),
    include_in_export INTEGER NOT NULL DEFAULT 1 CHECK (include_in_export IN (0, 1)),
    created_at      TEXT NOT NULL,
    updated_at      TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_report_fields_scope ON report_fields (department_id, field_scope, is_active, sort_order);
CREATE TRIGGER IF NOT EXISTS tr_report_fields_no_delete BEFORE DELETE ON report_fields
BEGIN SELECT RAISE(ABORT, 'report_fields cannot be deleted; deactivate the field instead'); END;

CREATE TABLE IF NOT EXISTS report_field_options (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    field_id   INTEGER NOT NULL REFERENCES report_fields(id),
    code       TEXT NOT NULL,        -- 保存される値。^[a-z0-9_]{1,40}$、項目の中で重複なし。作成後は変更不可
    label      TEXT NOT NULL,        -- 表示名。変えても保存済みの値は変わらない
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active  INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    UNIQUE (field_id, code)
);
-- 報告で使われている選択肢は削除させない（無効にする）。暗号化した値があれば使われているとみなす。
-- 以前の「いつでも削除させない」トリガー tr_report_field_options_no_delete は DROP してから作る
CREATE TRIGGER IF NOT EXISTS tr_report_field_options_no_delete_used BEFORE DELETE ON report_field_options
WHEN EXISTS (SELECT 1 FROM report_field_values v WHERE v.field_id = OLD.field_id
               AND (v.is_encrypted = 1 OR v.value_text = OLD.code
                    OR (v.value_text LIKE '[%' AND instr(v.value_text, '"' || OLD.code || '"') > 0)))
BEGIN SELECT RAISE(ABORT, 'report_field_options in use cannot be deleted; deactivate the option instead'); END;

-- 課のライン（「ラインごと」で管理する課。G-14 §6.7）
CREATE TABLE IF NOT EXISTS department_teams (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    department_id INTEGER NOT NULL REFERENCES departments(id),
    line_no       INTEGER,         -- 課の中の番号（1, 2, …。変えない。組織の CSV で書く。K-097）
    name          TEXT NOT NULL,   -- 表示名（例: 鈴木ライン。課長・管理者が変えられる。重なっても DB では止めない）
    sort_order    INTEGER NOT NULL DEFAULT 0,
    is_active     INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at    TEXT NOT NULL,
    updated_at    TEXT NOT NULL
);
-- 番号は課の中で重ならない。番号を空で足したら、その課の次の番号を振る（K-097）
CREATE UNIQUE INDEX IF NOT EXISTS ux_department_teams_line_no ON department_teams (department_id, line_no);
CREATE TRIGGER IF NOT EXISTS tr_department_teams_line_no AFTER INSERT ON department_teams
WHEN NEW.line_no IS NULL
BEGIN
  UPDATE department_teams SET line_no = (SELECT COALESCE(MAX(line_no), 0) + 1 FROM department_teams WHERE department_id = NEW.department_id AND id <> NEW.id)
   WHERE id = NEW.id;
END;
-- 前の形（番号が無く、名前が課の中で重ならない）の表は、migrate.php・DB の保守の「DB の形を新しくする」で作り直す
-- （schema_number_department_teams()。課ごとに並び順で番号を振り、今の名前を表示名にする。id は変えないので、課員・確認者のつながりは変わらない）
-- あとから足した列
ALTER TABLE departments ADD COLUMN review_scope TEXT NOT NULL DEFAULT 'department' CHECK (review_scope IN ('department', 'team'));   -- 管理の仕方
ALTER TABLE department_reviewers ADD COLUMN team_id INTEGER REFERENCES department_teams(id);   -- 担当のライン（NULL: 課全体の課では課の全員、ラインごとの課ではだれも見ない）
ALTER TABLE users ADD COLUMN team_id INTEGER REFERENCES department_teams(id);                  -- 今のライン

-- 組織の改訂で、課が引き継いだ改訂の前の課（G-14 §6.6）。後の課の確認者は、前の課の報告も見られる
CREATE TABLE IF NOT EXISTS department_successions (
    predecessor_department_id INTEGER NOT NULL REFERENCES departments(id),   -- 改訂の前の課
    successor_department_id   INTEGER NOT NULL REFERENCES departments(id),   -- 引き継いだ課
    created_by                INTEGER REFERENCES users(id),
    created_at                TEXT NOT NULL,
    PRIMARY KEY (predecessor_department_id, successor_department_id),
    CHECK (predecessor_department_id <> successor_department_id)
);

-- 共通の選択式の項目の、課ごとの選択肢（G-12 §6.5）
CREATE TABLE IF NOT EXISTS department_field_options (
    department_id INTEGER NOT NULL REFERENCES departments(id),
    field_id      INTEGER NOT NULL REFERENCES report_fields(id),   -- 共通の項目
    code          TEXT NOT NULL,                  -- 共通の選択肢のコード、または課で足した選択肢のコード（d<課ID>_o<番号>）
    label         TEXT NOT NULL DEFAULT '',       -- 共通の選択肢: この課での表示名（空なら共通のまま）。足した選択肢: 表示名
    is_added      INTEGER NOT NULL DEFAULT 0 CHECK (is_added IN (0, 1)),   -- 1 = 課で足した選択肢
    is_hidden     INTEGER NOT NULL DEFAULT 0 CHECK (is_hidden IN (0, 1)),  -- 1 = この課では出さない
    sort_order    INTEGER NOT NULL DEFAULT 0,
    updated_by    INTEGER REFERENCES users(id),
    updated_at    TEXT NOT NULL,
    PRIMARY KEY (department_id, field_id, code)
);

CREATE TABLE IF NOT EXISTS warning_words (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    word       TEXT NOT NULL UNIQUE,   -- 一般的な言葉だけ（実際の客先名は入れない）
    created_at TEXT NOT NULL
);
```

- `field_scope = 'project'` の項目は案件ブロックの中に、`'report'` の項目は報告全体に出る。
- `field_type = 'project'` の項目は、全体で 1 つだけ置ける（案件ブロックの見出しになる）。`field_scope` は `project` に固定し、無効にはできない。
- `settings_json` の中身:
  - `columns`: `[{key, label, type, options?}]`。`key` は `\A[a-z][a-z0-9_]{0,29}\z`、`type` は `single_text`・`multi_text`・`number`・`date`・`select`。
  - `max_rows`: 1〜50（既定 20）。
  - `show_when`: `{field: <項目のコード>, values: [...]}`。
  - 画面では、表の列を 1 行に 1 列ずつ `キー|名前|種類|選択肢1,選択肢2` の文字で入れ、表示の条件は項目のコードとカンマ区切りの値で入れる（G-12）。
- `is_searchable` は、検索（G-20）でキーワードを探す項目かどうか（共通編 §8.3）。
- `sort_order`: G-12 の ↑↓ のボタンで、同じ `field_scope`・同じ適用（共通か、その課か）の中で隣と入れ替え、そのまとまりを 10, 20, 30… で振り直す。

### 3.4 案件

```sql
CREATE TABLE IF NOT EXISTS projects (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    code          TEXT NOT NULL UNIQUE,     -- 例 P-0012。削除後も再利用しない
    alias         TEXT NOT NULL DEFAULT '', -- 客先が特定されない社内向けの呼び名。案件終了後に消す
    department_id INTEGER REFERENCES departments(id),
    is_active     INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    ended_on      TEXT,
    created_at    TEXT NOT NULL,
    updated_at    TEXT NOT NULL
);
```

客先名・案件名の列は持たない。

### 3.5 報告

```sql
CREATE TABLE IF NOT EXISTS report_records (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id          INTEGER NOT NULL REFERENCES users(id),
    department_id    INTEGER REFERENCES departments(id),   -- 作成時の所属課
    period           TEXT NOT NULL,                        -- YYYY-MM
    status           TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'submitted', 'confirmed')),
    revision         INTEGER NOT NULL DEFAULT 0,           -- 提出後に内容を変えるたびに +1
    unchanged        INTEGER NOT NULL DEFAULT 0 CHECK (unchanged IN (0, 1)),  -- 「前月から変更なし」で提出
    copied_from_id   INTEGER REFERENCES report_records(id), -- 引き継いだ前月の報告（過去の報告から写したときは写した元。G-04 §4.4）
    submitted_at     TEXT,
    confirmed_by     INTEGER REFERENCES users(id),
    confirmed_at     TEXT,
    is_legacy        INTEGER NOT NULL DEFAULT 0 CHECK (is_legacy IN (0, 1)),
    legacy_report_id INTEGER,
    free_text_purged_at TEXT,                              -- 保管期限で自由記述を消した日時
    deleted_at       TEXT,
    created_at       TEXT NOT NULL,
    updated_at       TEXT NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_report_user_period ON report_records (user_id, period) WHERE is_legacy = 0 AND deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS ix_report_dept_period ON report_records (department_id, period, status);

CREATE TABLE IF NOT EXISTS report_record_fields (
    report_id       INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
    field_id        INTEGER NOT NULL REFERENCES report_fields(id),
    label           TEXT NOT NULL,
    field_type      TEXT NOT NULL,
    field_scope     TEXT NOT NULL,
    confidentiality TEXT NOT NULL,
    sort_order      INTEGER NOT NULL,
    is_required     INTEGER NOT NULL,
    settings_json   TEXT NOT NULL,
    options_json    TEXT NOT NULL DEFAULT '[]',   -- その時点の選択肢（code, label）
    PRIMARY KEY (report_id, field_id)
);

CREATE TABLE IF NOT EXISTS report_projects (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    report_id  INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
    project_id INTEGER NOT NULL REFERENCES projects(id),
    sort_order INTEGER NOT NULL DEFAULT 0,
    UNIQUE (report_id, project_id)
);

CREATE TABLE IF NOT EXISTS report_field_values (
    report_id         INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
    field_id          INTEGER NOT NULL REFERENCES report_fields(id),
    report_project_id INTEGER NOT NULL DEFAULT 0,   -- 0 = 報告全体の項目、それ以外 = report_projects.id
    value_text        TEXT NOT NULL DEFAULT '',
    is_encrypted      INTEGER NOT NULL DEFAULT 0 CHECK (is_encrypted IN (0, 1)),
    has_warning       INTEGER NOT NULL DEFAULT 0 CHECK (has_warning IN (0, 1)),  -- 客先名らしい言葉が含まれた
    updated_at        TEXT NOT NULL,
    PRIMARY KEY (report_id, field_id, report_project_id)
);
CREATE INDEX IF NOT EXISTS ix_rfv_field ON report_field_values (field_id, value_text);  -- 選択式の集計用

CREATE TABLE IF NOT EXISTS report_value_history (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    report_id         INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
    field_id          INTEGER NOT NULL REFERENCES report_fields(id),
    report_project_id INTEGER NOT NULL DEFAULT 0,
    revision          INTEGER NOT NULL,
    old_value         TEXT NOT NULL,
    new_value         TEXT NOT NULL,
    is_encrypted      INTEGER NOT NULL DEFAULT 0 CHECK (is_encrypted IN (0, 1)),
    user_id           INTEGER NOT NULL REFERENCES users(id),
    created_at        TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS report_status_history (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    report_id   INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
    from_status TEXT,
    to_status   TEXT NOT NULL,
    user_id     INTEGER NOT NULL REFERENCES users(id),
    created_at  TEXT NOT NULL
);
```

### 3.6 確認

```sql
CREATE TABLE IF NOT EXISTS report_reviews (
    report_id        INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
    user_id          INTEGER NOT NULL REFERENCES users(id),
    checked_revision INTEGER NOT NULL,
    checked_at       TEXT NOT NULL,
    PRIMARY KEY (report_id, user_id)
);

CREATE TABLE IF NOT EXISTS report_field_comments (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    report_id         INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
    field_id          INTEGER REFERENCES report_fields(id),   -- NULL = 報告全体
    report_project_id INTEGER NOT NULL DEFAULT 0,
    user_id           INTEGER NOT NULL REFERENCES users(id),
    parent_id         INTEGER REFERENCES report_field_comments(id),
    comment_type      TEXT NOT NULL DEFAULT 'note' CHECK (comment_type IN ('request', 'confirm', 'note')),
    thread_status     TEXT CHECK (thread_status IN ('open', 'answered', 'resolved')),  -- 最初のコメントだけ
    resolved_by       INTEGER REFERENCES users(id),
    resolved_at       TEXT,
    comment_enc       TEXT NOT NULL,     -- 本文（暗号化）
    deleted_at        TEXT,
    created_at        TEXT NOT NULL,
    updated_at        TEXT NOT NULL,
    edited_at         TEXT,              -- 書いた人が直した日時（G-05 §6。あとから足した列。画面を開いたときにも足す）
    comment_form      TEXT NOT NULL DEFAULT '',   -- コメントの型（K-083。instruction・hearing・thanks・done・question・explain・consult。空は型の前のコメント）
    parts_enc         TEXT NOT NULL DEFAULT '',   -- 型の欄ごとの中身（JSON を暗号化。付加データ cmtparts:<報告>:<コメント>。直すときに欄へ戻す）
    conduct_flag      TEXT NOT NULL DEFAULT ''    -- gray = 評価・処遇の言い回しを警告のうえで送った（K-083。部長が見られる例外）
);
CREATE INDEX IF NOT EXISTS ix_comments_report ON report_field_comments (report_id, field_id, report_project_id, created_at);
CREATE INDEX IF NOT EXISTS ix_comments_open ON report_field_comments (thread_status) WHERE parent_id IS NULL;

-- 提出を促した記録（G-08 §6.3。画面の中で知らせる。メールは使わない。画面を開いたときにも作る）
CREATE TABLE IF NOT EXISTS report_reminders (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    period        TEXT NOT NULL,                              -- 促した月
    department_id INTEGER NOT NULL REFERENCES departments(id),
    user_id       INTEGER NOT NULL REFERENCES users(id),      -- 促された人
    sent_by       INTEGER NOT NULL REFERENCES users(id),      -- 促した課長・確認者
    created_at    TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_report_reminders_user ON report_reminders (user_id, period);

-- G-26 通勤定期代の精算書（K-063）。中身（上の欄・明細・仮払い）は JSON にして暗号化（付加データ「expense_sheets:<user_id>」）
CREATE TABLE IF NOT EXISTS expense_sheets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id),
    data_enc TEXT NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_expense_sheets_user ON expense_sheets (user_id, id);

-- G-27 目標管理（K-064）。付加データ: goal_sheets:<ID>・goal_sheet_comments:<シート ID>・goal_sheet_meetings:<シート ID>
CREATE TABLE IF NOT EXISTS goal_sheets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id),
    fiscal_year INTEGER NOT NULL,                    -- 年度（10 月 1 日〜翌 9 月 30 日）
    kind TEXT NOT NULL CHECK (kind IN ('general', 'leader', 'manager', 'sales', 'indirect')),   -- 様式の種類
    data_enc TEXT NOT NULL,                          -- 中身（本人の欄・課長の欄・コンピテンシー）の JSON を暗号化
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    UNIQUE (user_id, fiscal_year)
);
CREATE TABLE IF NOT EXISTS goal_sheet_comments (id INTEGER PRIMARY KEY AUTOINCREMENT, sheet_id INTEGER NOT NULL REFERENCES goal_sheets(id),
    user_id INTEGER NOT NULL REFERENCES users(id), parent_id INTEGER REFERENCES goal_sheet_comments(id), body_enc TEXT NOT NULL, created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS goal_sheet_meetings (id INTEGER PRIMARY KEY AUTOINCREMENT, sheet_id INTEGER NOT NULL REFERENCES goal_sheets(id),
    held_on TEXT NOT NULL, note_enc TEXT NOT NULL, created_by INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS goal_sheet_history (id INTEGER PRIMARY KEY AUTOINCREMENT, sheet_id INTEGER NOT NULL REFERENCES goal_sheets(id),
    user_id INTEGER NOT NULL REFERENCES users(id), action TEXT NOT NULL, created_at TEXT NOT NULL);

-- G-29 業務の振り返り（単価改定申請書の材料。dev_ono_check8_3_tanka だけの試作）。付加データ: tanka_sheets:<ID>・tanka_sheet_comments:<振り返り ID>
CREATE TABLE IF NOT EXISTS tanka_fields (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    department_id INTEGER REFERENCES departments(id),   -- NULL は共通項目（管理者）。課 ID は課別項目（課長・項目管理者）
    code TEXT NOT NULL,                                 -- はじめからある欄は決まったコード（appeal_skill など）、足した項目は f + 16 進
    label TEXT NOT NULL,
    field_type TEXT NOT NULL CHECK (field_type IN ('text', 'textarea', 'number', 'month', 'date')),   -- 画面からは number を選べない（金額の欄を作らせない）
    template_cell TEXT NOT NULL DEFAULT '',             -- 様式の欄の位置（A2 など）。空は足した項目（xlsx の様式の下の「追加の項目」）
    is_input INTEGER NOT NULL DEFAULT 1,                -- 入力する（しないなら画面に出さず、保存のときに値を消す）
    is_required INTEGER NOT NULL DEFAULT 0,             -- 必須（提出のときだけ見る）
    is_carry INTEGER NOT NULL DEFAULT 0,                -- 前回から写せる
    placeholder TEXT NOT NULL DEFAULT '', help_text TEXT NOT NULL DEFAULT '', max_length INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_tanka_fields_code ON tanka_fields (IFNULL(department_id, 0), code);
CREATE TABLE IF NOT EXISTS tanka_sheets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id),
    department_id INTEGER REFERENCES departments(id),   -- 作ったときの課（その課の課別項目を使う）
    status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'submitted')),
    data_enc TEXT NOT NULL,                             -- 値の JSON（項目のコード => 値）を暗号化。単価は持たない
    submitted_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS tanka_sheet_comments (id INTEGER PRIMARY KEY AUTOINCREMENT, sheet_id INTEGER NOT NULL REFERENCES tanka_sheets(id),
    user_id INTEGER NOT NULL REFERENCES users(id), parent_id INTEGER REFERENCES tanka_sheet_comments(id), body_enc TEXT NOT NULL, created_at TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS tanka_sheet_history (id INTEGER PRIMARY KEY AUTOINCREMENT, sheet_id INTEGER NOT NULL REFERENCES tanka_sheets(id),
    user_id INTEGER NOT NULL REFERENCES users(id), action TEXT NOT NULL, created_at TEXT NOT NULL);
```

### 3.7 臨時の調査

```sql
-- 既存の DB は department_id が NOT NULL のため、migrate.php が表を作り直す（schema_make_survey_department_nullable()。外部キーを止めて写し、件数と外部キーを確かめる）
CREATE TABLE IF NOT EXISTS adhoc_requests (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    department_id     INTEGER REFERENCES departments(id),   -- 作成した課長の課。NULL は全課共通の調査（システム管理者・補佐が作る。G-11 §10。K-066）
    title             TEXT NOT NULL,
    requester         TEXT NOT NULL DEFAULT '',
    purpose           TEXT NOT NULL DEFAULT '',
    result_visibility TEXT NOT NULL DEFAULT 'summary' CHECK (result_visibility IN ('summary', 'detail')),
    target_type       TEXT NOT NULL DEFAULT 'all' CHECK (target_type IN ('all', 'users')),
                      -- all = 課の全員（公開の時点で adhoc_request_targets に展開）、users = 選んだ人（保存のときに入れる）
    is_template       INTEGER NOT NULL DEFAULT 0 CHECK (is_template IN (0, 1)),
    status            TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'open', 'closed')),
    due_at            TEXT,
    created_by        INTEGER NOT NULL REFERENCES users(id),
    opened_at         TEXT,
    closed_at         TEXT,
    deleted_at        TEXT,
    created_at        TEXT NOT NULL,
    updated_at        TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS adhoc_request_fields (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id      INTEGER NOT NULL REFERENCES adhoc_requests(id) ON DELETE CASCADE,
    source_field_id INTEGER REFERENCES report_fields(id),  -- 月次の項目を使う場合
    label           TEXT NOT NULL,
    field_type      TEXT NOT NULL,
    confidentiality TEXT NOT NULL DEFAULT 'internal',
    is_required     INTEGER NOT NULL DEFAULT 0,
    help_text       TEXT NOT NULL DEFAULT '',
    settings_json   TEXT NOT NULL DEFAULT '{}',
    options_json    TEXT NOT NULL DEFAULT '[]',
    sort_order      INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS adhoc_request_targets (
    request_id INTEGER NOT NULL REFERENCES adhoc_requests(id) ON DELETE CASCADE,
    user_id    INTEGER NOT NULL REFERENCES users(id),     -- 対象者を人で保存する（target_type を参照）
    PRIMARY KEY (request_id, user_id)
);

-- 全課共通の調査の結果を見られる人（依頼元の担当など。調査ごとに管理者・補佐が指定する。集計だけを見る。G-11 §10。K-067）
CREATE TABLE IF NOT EXISTS adhoc_request_viewers (
    request_id INTEGER NOT NULL REFERENCES adhoc_requests(id) ON DELETE CASCADE,
    user_id    INTEGER NOT NULL REFERENCES users(id),
    PRIMARY KEY (request_id, user_id)
);

CREATE TABLE IF NOT EXISTS adhoc_responses (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id   INTEGER NOT NULL REFERENCES adhoc_requests(id) ON DELETE CASCADE,
    user_id      INTEGER NOT NULL REFERENCES users(id),
    submitted_at TEXT,
    created_at   TEXT NOT NULL,
    updated_at   TEXT NOT NULL,
    UNIQUE (request_id, user_id)
);

CREATE TABLE IF NOT EXISTS adhoc_response_values (
    response_id      INTEGER NOT NULL REFERENCES adhoc_responses(id) ON DELETE CASCADE,
    request_field_id INTEGER NOT NULL REFERENCES adhoc_request_fields(id) ON DELETE CASCADE,
    value_text       TEXT NOT NULL DEFAULT '',
    is_encrypted     INTEGER NOT NULL DEFAULT 0 CHECK (is_encrypted IN (0, 1)),
    has_warning      INTEGER NOT NULL DEFAULT 0 CHECK (has_warning IN (0, 1)),
    PRIMARY KEY (response_id, request_field_id)
);
```

質問の種類（`adhoc_request_fields.field_type`）は `single_text`・`multi_text`・`number`・`date`・`month`・`select`・`radio`・`checkbox`・`multi_check`。`table` と `project` は使わない。

### 3.7.1 要望・依頼（G-22）

```sql
CREATE TABLE IF NOT EXISTS support_requests (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id       INTEGER NOT NULL REFERENCES users(id),        -- 出した人
    department_id INTEGER REFERENCES departments(id),           -- 出したときの課
    kind          TEXT NOT NULL CHECK (kind IN ('improvement', 'task', 'bug', 'question')),
    urgency       TEXT NOT NULL DEFAULT 'normal' CHECK (urgency IN ('normal', 'urgent')),
    screen_code   TEXT NOT NULL DEFAULT '',                     -- 関係する画面（G-02 など。空は指定しない）
    title_enc     TEXT NOT NULL DEFAULT '',                     -- 件名（暗号化。文脈 sreq_title:<ID>）
    body_enc      TEXT NOT NULL DEFAULT '',                     -- 内容（暗号化。文脈 sreq_body:<ID>）
    has_warning   INTEGER NOT NULL DEFAULT 0 CHECK (has_warning IN (0, 1)),
    status        TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'reviewing', 'in_progress', 'testing', 'release_waiting', 'released', 'done', 'declined', 'withdrawn')),
    source_path   TEXT NOT NULL DEFAULT '',                     -- 開いていた画面（G-22 §4。決まった問い合わせの項目だけ）
    client_text   TEXT NOT NULL DEFAULT '',                     -- 出したときの端末（PC／スマートフォン、ブラウザー・OS の名前）
    inquiry_code  TEXT NOT NULL DEFAULT '',                     -- エラーの画面のお問い合わせ番号（任意。E-MMDD-XXXX。G-28。あとから ALTER TABLE で足す）
    origin_user_id INTEGER REFERENCES users(id),               -- もとの依頼者（任意。補佐（開発担当）が一般職などから受けて起票したとき。G-22・K-088。あとから ALTER TABLE で足す）
    requester_seen_message_id INTEGER NOT NULL DEFAULT 0,       -- 出した人が最後に見たやり取りの番号（「回答あり」の判定）
    last_activity_at TEXT NOT NULL,
    closed_at     TEXT,                                         -- 完了・見送り・取り下げの日時
    created_at    TEXT NOT NULL,
    updated_at    TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_support_requests_user ON support_requests (user_id, last_activity_at);
CREATE INDEX IF NOT EXISTS ix_support_requests_status ON support_requests (status, last_activity_at);

CREATE TABLE IF NOT EXISTS support_request_messages (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    request_id    INTEGER NOT NULL REFERENCES support_requests(id),
    user_id       INTEGER NOT NULL REFERENCES users(id),
    is_staff      INTEGER NOT NULL DEFAULT 0 CHECK (is_staff IN (0, 1)),   -- 1 = 管理者・補佐の返信
    body_enc      TEXT NOT NULL DEFAULT '',                     -- 本文（暗号化。文脈 sreq_msg:<要望ID>:<ID>。状態の変更だけなら空）
    status_change TEXT CHECK (status_change IS NULL OR status_change IN ('open', 'reviewing', 'in_progress', 'testing', 'release_waiting', 'released', 'done', 'declined', 'withdrawn')),
    created_at    TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_support_request_messages_request ON support_request_messages (request_id, id);
```

保管期限による削除の対象にはしていない（期間は未決。仮設定 K-044）。

### 3.7.2 便利機能（A・B・C・D・G・J）

```sql
CREATE TABLE IF NOT EXISTS support_reply_templates (id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL DEFAULT '', body TEXT NOT NULL, sort_order INTEGER NOT NULL DEFAULT 0,
    updated_by INTEGER REFERENCES users(id), created_at TEXT NOT NULL, updated_at TEXT NOT NULL);           -- B 返信の定型文
CREATE TABLE IF NOT EXISTS update_notices (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, body TEXT NOT NULL DEFAULT '',
    show_from TEXT NOT NULL, show_until TEXT NOT NULL, source_request_id INTEGER REFERENCES support_requests(id),
    created_by INTEGER REFERENCES users(id), updated_by INTEGER REFERENCES users(id), created_at TEXT NOT NULL, updated_at TEXT NOT NULL);   -- A 更新のお知らせ
CREATE TABLE IF NOT EXISTS faq_entries (id INTEGER PRIMARY KEY AUTOINCREMENT, question TEXT NOT NULL, answer TEXT NOT NULL, sort_order INTEGER NOT NULL DEFAULT 0,
    source_request_id INTEGER REFERENCES support_requests(id), updated_by INTEGER REFERENCES users(id), created_at TEXT NOT NULL, updated_at TEXT NOT NULL);   -- J よくある質問
CREATE TABLE IF NOT EXISTS faq_chat_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, asked_at TEXT NOT NULL, user_id INTEGER REFERENCES users(id),
    role TEXT NOT NULL CHECK (role IN ('member', 'reviewer', 'final', 'staff')), screen_code TEXT NOT NULL DEFAULT '', question_enc TEXT NOT NULL DEFAULT '', category TEXT,
    result TEXT NOT NULL CHECK (result IN ('matched', 'no_match', 'vague', 'unrelated', 'abusive', 'distress', 'sensitive', 'emergency', 'retirement', 'category')), is_ignored INTEGER NOT NULL DEFAULT 0 CHECK (is_ignored IN (0, 1)),
    distress_level TEXT CHECK (distress_level IN ('urgent', 'concern', 'retirement', 'credential', 'violence', 'sabotage')),  -- 知らせる理由（G-25 §2.8・§2.10・§2.13・§2.6・§2.18）
    handled_at TEXT, handled_by INTEGER REFERENCES users(id),
    shown_faq_ids TEXT NOT NULL DEFAULT '', feedback TEXT NOT NULL DEFAULT '' CHECK (feedback IN ('', 'solved', 'unsolved', 'asked')), feedback_faq_id INTEGER,
    request_id INTEGER REFERENCES support_requests(id), feedback_at TEXT);   -- G-25 §2.7 チャットの記録（question_enc は「faq_chat:<ID>」で暗号化）
CREATE INDEX IF NOT EXISTS ix_faq_chat_logs_asked_at ON faq_chat_logs (asked_at);
-- あとから足した列: faq_entries.category TEXT NOT NULL DEFAULT ''（分野。G-25 §2.3。空は「そのほか」。画面を開いたときにも無ければ足す）
CREATE TABLE IF NOT EXISTS org_schedules (id INTEGER PRIMARY KEY AUTOINCREMENT, apply_on TEXT NOT NULL, csv_text TEXT NOT NULL, change_count INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'scheduled' CHECK (status IN ('scheduled', 'applied', 'failed', 'cancelled')), result_text TEXT NOT NULL DEFAULT '',
    created_by INTEGER REFERENCES users(id), created_at TEXT NOT NULL, finished_at TEXT);   -- G 組織の改訂の予約（取り込んだ CSV を持つ）
-- support_requests に後から足す列: plan_text TEXT NOT NULL DEFAULT ''（D 対応の予定）、merged_into_id INTEGER（C まとめた先）
-- app_state の maintenance（F メンテナンス中。JSON: until・message・started_by・started_at）
```

### 3.8 仕組み

```sql
CREATE TABLE IF NOT EXISTS request_keys (
    request_key TEXT PRIMARY KEY,
    user_id     INTEGER NOT NULL,
    action      TEXT NOT NULL,          -- 例 report.save
    status      TEXT NOT NULL CHECK (status IN ('processing', 'done')),
    result_url  TEXT,                   -- 1 回目の転送先
    created_at  TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS access_logs (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id    INTEGER,                 -- ログイン失敗のときは NULL
    action     TEXT NOT NULL CHECK (action IN ('view', 'export', 'admin', 'auth')),
    target     TEXT NOT NULL,
    ip_address TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL,
    acted_as_deputy INTEGER NOT NULL DEFAULT 0 CHECK (acted_as_deputy IN (0, 1))   -- 補佐としての管理の操作・出力（あとから ALTER TABLE で足す）
);
CREATE INDEX IF NOT EXISTS ix_access_logs_created ON access_logs (created_at);
CREATE INDEX IF NOT EXISTS ix_access_logs_target ON access_logs (target);

-- エラーの記録（G-28。K-079 の第 1 段）。処理の誤り・止まったエラーごとに 1 行。報告の中身・パスワード・URL の ? のあと・関数の引数は入れない
CREATE TABLE IF NOT EXISTS error_events (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    inquiry_code   TEXT NOT NULL UNIQUE,     -- お問い合わせ番号（E-MMDD-XXXX。XXXX は紛らわしい文字を除いた 4 文字）。エラーの画面に出す
    kind           TEXT NOT NULL CHECK (kind IN ('exception', 'fatal')),   -- 処理の誤り／止まった（時間切れ・メモリ不足など）
    request_method TEXT NOT NULL DEFAULT '', -- GET・POST・CLI
    request_path   TEXT NOT NULL DEFAULT '', -- 画面の場所（? のあとは残さない）
    user_id        INTEGER,                  -- ログインしていた人（外部キーにしない。消えた人の記録も残す）
    error_class    TEXT NOT NULL DEFAULT '',
    error_message  TEXT NOT NULL DEFAULT '', -- 1000 文字まで
    location       TEXT NOT NULL DEFAULT '', -- app/ からの場所と行（サーバーのフォルダーの名前は入れない）
    trace_text     TEXT NOT NULL DEFAULT '', -- 呼び出しの経路（関数の名前と場所。12 段まで。引数は入れない）
    php_version    TEXT NOT NULL DEFAULT '',
    created_at     TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_error_events_created ON error_events (created_at);

-- ライトプラン（SSH なし）での DB の保守（G-28 §10。K-084）。鍵の秘密の部分・写しの中身は DB に入れない
CREATE TABLE IF NOT EXISTS db_maint_keys (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id),   -- 持ち主（システム管理者）
    label TEXT NOT NULL DEFAULT '',                  -- 端末の名前
    key_id TEXT NOT NULL UNIQUE,                     -- 公開鍵 2 つの SHA-256 の頭 8 バイト（見比べる文字のもと）
    enc_pub TEXT NOT NULL,                           -- 暗号化用の公開鍵（RSA-3072。PEM）
    sign_pub TEXT NOT NULL,                          -- 署名用の公開鍵（RSA-3072。PEM）
    created_at TEXT NOT NULL,
    revoked_at TEXT,
    approved_at TEXT,                                -- 鍵の承認の日時（補佐（開発担当）の鍵は承認するまで使えない。システム管理者の鍵は登録の日時。K-091）
    approved_by INTEGER REFERENCES users(id)
);

-- アクセス中の利用者（G-28 §11。K-093）。ログインごとに 1 行。セッションの ID は残さずハッシュを鍵にする。1 日より古いものは片付ける
CREATE TABLE IF NOT EXISTS active_sessions (
    session_key TEXT PRIMARY KEY,                  -- セッションの ID の SHA-256
    user_id INTEGER NOT NULL REFERENCES users(id),
    login_at TEXT NOT NULL,
    last_seen_at TEXT NOT NULL,                    -- 最後の操作（1 分に 1 回だけ書く）
    client_text TEXT NOT NULL DEFAULT ''           -- 端末の種類（版は残さない）
);
CREATE INDEX IF NOT EXISTS ix_active_sessions_seen ON active_sessions (last_seen_at);

-- 強制ログアウトの記録（G-28 §11。K-093。本人のホームに 7 日知らせる）
CREATE TABLE IF NOT EXISTS forced_logouts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id),   -- ログインを切られた人
    actor_id INTEGER NOT NULL REFERENCES users(id),  -- 切った人
    actor_name TEXT NOT NULL,
    actor_role TEXT NOT NULL,
    reason TEXT NOT NULL,
    created_at TEXT NOT NULL,
    logout_at TEXT NOT NULL,                         -- 切る時刻（押してから 1 分後。K-095）
    applied_at TEXT                                  -- 切った時刻（その人の次の操作で当てる）
);
CREATE INDEX IF NOT EXISTS ix_forced_logouts_user ON forced_logouts (user_id, applied_at);

-- 補佐（開発担当）の保守の承認（G-28 §10.8。K-079 の第 2 段・K-091）。システム管理者か、ふつうの補佐が出す。14 日。いつでも取り消せる
CREATE TABLE IF NOT EXISTS db_maint_approvals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    lead_user_id INTEGER NOT NULL REFERENCES users(id),   -- 承認を受けた補佐（開発担当）
    approved_by INTEGER NOT NULL REFERENCES users(id),    -- 承認した人
    approved_at TEXT NOT NULL,
    expires_at TEXT NOT NULL,                             -- 出した日時から 14 日
    revoked_at TEXT,
    revoked_by INTEGER REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS db_maint_exports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    export_code TEXT NOT NULL UNIQUE,                -- 写しの番号（ファイル名）
    created_by INTEGER NOT NULL REFERENCES users(id),
    key_ids TEXT NOT NULL DEFAULT '',                -- 読める鍵（key_id をカンマで）
    fingerprint_json TEXT NOT NULL DEFAULT '{}',     -- 表ごとの印（取り込むときに、写しのあとでサーバーの DB が変わっていないかを見る）
    created_at TEXT NOT NULL,
    imported_at TEXT                                 -- この写しから取り込んだ日時（2 回は取り込まない）
);

CREATE TABLE IF NOT EXISTS db_maint_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kind TEXT NOT NULL CHECK (kind IN ('key_add', 'key_revoke', 'export', 'migrate', 'backup', 'import', 'revert', 'key_approve', 'approval_grant', 'approval_revoke')),   -- 種類を足すときは表を作り直す（schema_widen_db_maint_event_kinds()）
    user_id INTEGER REFERENCES users(id),
    detail TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS login_throttle (
    throttle_key TEXT PRIMARY KEY,      -- ip:<IP アドレス>
    failures     INTEGER NOT NULL DEFAULT 0,
    locked_until TEXT,
    updated_at   TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS comment_templates (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    department_id INTEGER NOT NULL REFERENCES departments(id),
    body          TEXT NOT NULL,                -- 定型文（300 文字まで）
    sort_order    INTEGER NOT NULL DEFAULT 0,
    updated_by    INTEGER REFERENCES users(id),
    created_at    TEXT NOT NULL,
    updated_at    TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_comment_templates_dept ON comment_templates (department_id, sort_order);

-- 自分だけのコメントの定型文（G-19）
CREATE TABLE IF NOT EXISTS personal_comment_templates (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id    INTEGER NOT NULL REFERENCES users(id),
    body       TEXT NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_personal_comment_templates_user ON personal_comment_templates (user_id, sort_order);

CREATE TABLE IF NOT EXISTS ui_messages (
    msg_key    TEXT PRIMARY KEY,               -- 既定の文言（コードの msg('…') の文）
    body       TEXT NOT NULL,                  -- 課長が変えた文言
    updated_by INTEGER REFERENCES users(id),
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS app_state (
    name  TEXT PRIMARY KEY,
    value TEXT NOT NULL
);
```

- `comment_templates`: 課長が G-19 で用意するコメントの定型文。課ごと。コメントからは参照しない（選ぶと本文に写す）ので、物理削除する。暗号化しない（業務の中身を書かない前提の定型文）。
- `ui_messages`: 課長が G-17 で変えた文言だけを持つ（変えていない文言は行がない）。全体で 1 つ（課ごとには持たない）。暗号化しない（業務の中身ではない）。

- `login_throttle`: 存在しない ID・無効の ID でログインに失敗したとき、IP アドレスごとに数える。ロックまでの回数と時間は利用者と同じ（`login_max_failures`・`login_lock_minutes`）。
- `app_state`: 今使う名前は `housekeeping`（1 日 1 回の後片付けを最後に行った日）、`project_seq`（案件コードの最後の番号。G-13）、`management_department_id`（システムの管理担当の課。G-14 §6.7）。

### 3.10 困った書き込み（K-083。共通編 §16）

```sql
CREATE TABLE IF NOT EXISTS conduct_alerts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    source_kind TEXT NOT NULL CHECK (source_kind IN ('report_comment', 'report_body')),
    report_id INTEGER NOT NULL REFERENCES report_records(id),
    comment_id INTEGER REFERENCES report_field_comments(id),
    department_id INTEGER REFERENCES departments(id),
    reason TEXT NOT NULL CHECK (reason IN ('recipient', 'gray', 'complaint', 'distress')),
    reporter_id INTEGER REFERENCES users(id),        -- 知らせた人（受け取った本人）。システムが作った知らせは NULL
    subject_user_id INTEGER NOT NULL REFERENCES users(id),   -- 書いた人
    counterpart_user_id INTEGER REFERENCES users(id),        -- 受け取った人
    head_user_id INTEGER REFERENCES users(id),       -- 知らせを作ったときの課の部長
    stage TEXT NOT NULL CHECK (stage IN ('head', 'hr')),   -- 今の受け取る段（部長・人財管理者）
    escalation_reason TEXT,   -- no_head・party・vote・days
    escalated_at TEXT,
    vote_due_at TEXT,         -- 補佐たちの判定の期限（recipient・gray だけ）
    status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'handled')),
    handled_by INTEGER REFERENCES users(id),
    handled_at TEXT,
    created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_report_comment_history_comment ON report_comment_history (comment_id, id)
CREATE INDEX IF NOT EXISTS ix_conduct_alerts_status ON conduct_alerts (status, stage)

CREATE TABLE IF NOT EXISTS conduct_votes (
    alert_id INTEGER NOT NULL REFERENCES conduct_alerts(id),
    voter_id INTEGER NOT NULL REFERENCES users(id),
    vote TEXT NOT NULL CHECK (vote IN ('allow', 'out')),
    voted_at TEXT NOT NULL,
    PRIMARY KEY (alert_id, voter_id)
);

CREATE TABLE IF NOT EXISTS conduct_block_counts (
    counted_on TEXT NOT NULL,
    place_code TEXT NOT NULL,   -- report_comment・report_body・goal_comment・goal_meeting・support_request・survey
    category TEXT NOT NULL,     -- abuse・sarcasm・evaluation・sexual・family
    verdict TEXT NOT NULL CHECK (verdict IN ('block', 'gray', 'gray_sent')),
    count INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (counted_on, place_code, category, verdict)
);

CREATE TABLE IF NOT EXISTS report_comment_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    comment_id INTEGER NOT NULL REFERENCES report_field_comments(id),
    report_id INTEGER NOT NULL REFERENCES report_records(id) ON DELETE CASCADE,
    old_enc TEXT NOT NULL DEFAULT '',   -- 直す前の文（暗号化。付加データ cmthist:<報告>:<コメント>:<ID>）
    edited_by INTEGER NOT NULL REFERENCES users(id),
    edited_at TEXT NOT NULL
);
```

- `conduct_alerts.reason`: `recipient`（受け取った本人が「この文は困る」と知らせた）・`gray`（評価・処遇の言い回しを含む文）・`complaint`（本人の返信・本文の被害の訴え）・`distress`（心の不調らしい文）。
- `conduct_alerts.escalation_reason`: `no_head`（課に部長がいない）・`party`（部長が当事者）・`vote`（補佐たちの判定でアウトが過半数）・`days`（部長の段で 7 日）。
- 知らせのあった報告・コメントは、保管期限で消さない（§5）。

---

## 4. 暗号化する列のまとめ

| テーブル | 列 | 条件 |
|---|---|---|
| `users` | `totp_secret_enc` | 常に |
| `report_field_values` | `value_text` | 自由記述の項目（`table` を含む）、または「限定」の項目（`is_encrypted = 1`） |
| `report_value_history` | `old_value`、`new_value` | 同上 |
| `report_field_comments` | `comment_enc` | 常に |
| `report_field_comments` | `parts_enc` | 型のあるコメント（K-083）。型の欄ごとの中身の JSON |
| `report_comment_history` | `old_enc` | 常に（直す前の文） |
| `adhoc_response_values` | `value_text` | 自由記述の質問、または「限定」の質問 |
| `user_backup_codes` | `code_enc` | 常に（古いコードと、1 回限りだった前の版で使ったコードは NULL） |
| `lead_recovery_requests` | `first_half_enc` | 常に |
| `support_requests` | `title_enc`、`body_enc` | 常に |
| `support_request_messages` | `body_enc` | 常に |
| `faq_chat_logs` | `question_enc` | 残すとき |
| `expense_sheets` | `data_enc` | 常に |
| `goal_sheets` | `data_enc` | 常に |
| `goal_sheet_comments` | `body_enc` | 常に |
| `goal_sheet_meetings` | `note_enc` | 常に |
| `tanka_sheets` | `data_enc` | 常に（`dev_ono_check8_3_tanka` だけ） |
| `tanka_sheet_comments` | `body_enc` | 常に（同上） |

付加データ（共通編 §8.2）は次のとおり。

| データ | 付加データ |
|---|---|
| 値 | `rfv:<report_id>:<field_id>:<report_project_id>` |
| 変更履歴 | `rvh:<report_id>:<field_id>:<report_project_id>:<revision>:old`（変更後は `:new`） |
| コメント | `cmt:<report_id>:<コメントの id>` |
| コメントの型の欄 | `cmtparts:<report_id>:<コメントの id>` |
| 直す前のコメント | `cmthist:<report_id>:<コメントの id>:<履歴の id>` |
| 臨時の調査の回答 | `arv:<response_id>:<request_field_id>` |
| 2 段階認証 | `totp:<user_id>` |
| 予備のコード | `bkcode:<user_id>:<コードの id>` |
| 補佐（開発担当）の復旧の仮のパスワードの前半 | `leadrec:<申請の id>` |
| 要望・依頼の件名・本文 | `sreq_title:<id>`・`sreq_body:<id>` |
| 要望・依頼のやり取り | `sreq_msg:<要望・依頼の id>:<やり取りの id>` |
| よくある質問の記録 | `faq_chat:<id>` |
| 通勤定期代の精算書 | `expense_sheets:<user_id>` |
| 目標管理 | `goal_sheets:<id>`・`goal_sheet_comments:<シートの id>`・`goal_sheet_meetings:<シートの id>` |

- 暗号化する列を増やしたら、鍵の入れ替え（`app/bin/rotate_key.php` の `rotate_key_targets()`）と `tools/test/smoke_key_rotation.py` にも足す。

- 移行した報告の `report_date`（日付）は暗号化しない。
- 選択式などの項目に「限定」を付け外したときは、既存の `report_field_values` を暗号化し直すか復号し、`report_record_fields.confidentiality` も書き換える。変更履歴は暗号化し直さない。

---

## 5. 保管期限と後片付け

1 日 1 回、ログイン画面を開いたとき（GET を含む、だれでも）に `housekeeping_daily()` で行う。最後に行った日は `app_state` の `housekeeping` に入れ、同じ日には 2 回行わない。

| 対象 | 条件 | 処理 |
|---|---|---|
| 自由記述 | 確認完了から `free_text_retention_months` を過ぎた報告 | 自由記述（`single_text`・`multi_text`・`table`）の値と、その変更履歴の変更前・変更後を空にする（`is_encrypted = 0`、`has_warning = 0`）。報告のコメントの本文もすべて空にする。`free_text_purged_at` を入れる。選択式の値は残す（「限定」の値は暗号化のまま残る） |
| 報告 | 対象月（年月）が今日から `report_retention_years` より前（移行した報告も含む） | 物理削除（コメント・チェック・履歴も）。その報告を指す `copied_from_id` は先に NULL にする |
| 削除した報告 | `deleted_at` から `trash_days` を過ぎた | 物理削除 |
| 削除したコメント | 同上 | 本文を空にする。返信のないものは物理削除し、返信のあるものは本文が空のまま残す |
| 削除した臨時の調査 | 同上 | 物理削除 |
| 送信の番号 | `request_key_hours` を過ぎた | 削除 |
| 端末の記憶 | `expires_at` を過ぎた | 削除 |
| `login_throttle` | ロック中でなく、最後の更新から `request_key_hours` を過ぎた | 削除 |
| 困った書き込みの知らせがあった報告 | `conduct_alerts` にある報告・コメント | 自由記述を空にすること・報告とコメントと直す前の文の削除をしない（`conduct_alert_protected_report_ids()`・`conduct_alert_protected_comment_ids()`） |
| 削除したコメント（上司が消したもの） | 受け取った本人に中身を見せるため | 30 日で消さず、報告の保管期限まで残す。報告の本人が消したものだけ、直す前の文を先に消してから消す |
| エラーの記録（`error_events`） | 作ってから 90 日（`ERROR_EVENT_KEEP_DAYS`）を過ぎた | 削除（`error_event_purge()`） |
| DB の保守の写し（`app/maintenance/*.rkx`） | 新しい 3 つより古い | 写しを作るたびに消す（`DB_MAINT_SERVER_EXPORT_KEEP`。システム管理者の手元には道具で 3 世代残す） |
| 提出を促した記録（`report_reminders`） | 作ってから 1 年を過ぎた | 削除（`retention_run()`） |
| 記録 | 会社が決める期間（未決） | 削除はまだ作っていない |

---

## 6. 既存データの移行

`php app/bin/migrate_legacy.php [--db=<DB>] [--dry-run]` で行う。基本設計書 §13。先に `app/bin/migrate.php` でテーブルを作っておく。`--dry-run` は確認と、割り当てる予定のログイン ID を出すだけで、何も変えない。

1. WAL を書き戻してから、DB のコピーを `app/backups/before_legacy_migration_<YYYYmmdd_HHMMSS>.sqlite`（権限 600）に取る（`--dry-run` では取らない）。
2. 全件を確かめる（ユーザーの `login_id` の割り当て、報告の日付の形式、報告を書いた人がいるか、コメントの `field_name` が 6 項目のどれか）。1 件でも問題があれば何もせずに、問題の一覧を出して終わる。
   - ログイン ID は、メールアドレスの `@` より前から作る。使えない文字は `_` にし、3 文字に満たなければ `user<id>` にする。重複すれば番号を足す。
3. 1 つのトランザクションで次を行う。
   - 利用者: `login_id` と、同じ値を `username` に入れる。`must_change_password = 1` にする。`display_name` が空なら、その人の最新の報告の `name`（20 文字以内のとき）か `login_id` を入れる。
   - 6 項目（`report_date`, `name`, `subject`, `content`, `issues`, `remarks`）を、共通（`department_id` が NULL）・報告全体（`field_scope = 'report'`）・社外秘・**無効**の項目として `report_fields` に登録する。移行した報告の表示だけに使う。並び順は 910〜960。種類は `report_date` が `date`、`name`・`subject` が `single_text`（最大 400 文字）、`content`・`issues`・`remarks` が `multi_text`（最大 20,000 文字）。課は作らない（`create_user.php --dept` か G-14 で作る）。
   - `reports` の各行を `report_records`（`is_legacy = 1`、`period` は日付の年月、`status = 'confirmed'`、`submitted_at` は元の `created_at`、`confirmed_at` は元の `updated_at`、`confirmed_by` は NULL、`department_id` は書いた人の今の課）と `report_record_fields`・`report_field_values` に移す。`report_date` は暗号化せず、ほかの 5 項目は暗号化する。`has_warning` も計算する。空の値は入れない。
   - `comments` を `report_field_comments`（`comment_type = 'note'`、返信なし）に移す。本文は暗号化する。報告がなくなっているコメントは飛ばす。同じ報告・同じ人・同じ作成日時・同じ項目のものは移行済みとみなす。
   - 元の `reports`・`comments` を `legacy_reports`・`legacy_comments` に名前を変えて残す。
4. コミットのあと、報告の件数（移行元の件数と `is_legacy = 1` の件数）を比べて「OK」か「不一致」を出す。不一致でも元には戻さない。コメントの件数は比べない。
5. 確認が終わったら、本番では `legacy_reports`・`legacy_comments`（平文）を消す。

何度流しても同じ結果になるよう、`legacy_report_id` で移行済みかを判定する。`legacy_reports`・`legacy_comments` があれば、それを移行元にする。

### 6.1 tomato（dev_hasimoto のシステム）の DB の取り込み（2026-11-24）

tomato の DB は、この DB と同じ名前で中身の違う表（`users`・`report_fields`・`report_field_options`・`report_field_values`）を持つので、§6 のように同じファイルの中では移行できない（`migrate.php` が「no such column: department_id」で止まる）。別のファイルとして読んで取り込む。

- `php app/bin/import_tomato.php --from=<tomato の reports.sqlite> [--db=<DB>] [--dry-run]`。先に `migrate.php` でテーブルを作っておく。tomato の DB は読むだけ（PHP 8.1 以上は読み取り専用で開く）。
- 確かめ（問題が 1 件でもあれば何もしない）: ログイン ID（§6 と同じ作り方。この DB に同じ ID の人がいれば番号を足さずに止める。同じ人を 2 人にしないため）、報告の日付の形、報告を書いた人、追加した項目の型、コメントの項目（6 項目か追加した項目）。
- 控え `app/backups/before_tomato_import_<日時>.sqlite` を取り、1 つのトランザクションで足す。
  - 利用者: 新しく足す（`password_hash` はそのまま。`must_change_password = 1`、2 段階認証は未設定。役職・管理者はそのまま。所属の課はなし。上司（`manager_id`）は持ってこない）。
  - 項目: 6 項目は §6 と同じ（あれば使う）。tomato で追加した項目（`is_system = 0`。ただし内容・課題・備考は 6 項目）は `tomato_<コード>` の無効の項目にする。型は text → single_text、textarea → multi_text、number・date・select・radio はそのまま、checkbox → multi_check。選択肢のコードは `o<tomato の選択肢 ID>`。
  - 報告: `is_legacy = 1`・確認完了・課なしで足す（`legacy_report_id` は NULL）。追加した項目の値も入れる（選択肢はコード、チェックボックスはコードの JSON 配列）。自由記述とコメントは暗号化する。
  - 取り込んだ印 `app_state.tomato_import_done` を残す（2 回目は何もしない）。記録 `admin import:tomato;users=…;reports=…;comments=…`。
- 課を決めたあと（G-14 か組織の CSV）、`--fill-departments` で、課のない取り込んだ報告に書いた人の今の課を入れる。
- 試した結果（tomato の写しに追加した項目 3 個・値・追加した項目へのコメントを入れて）: 利用者 8・報告 11・コメント 6 を取り込み、画面で値とコメントが読めること、同じ ID の人がいると止まること、2 回目は何もしないこと、tomato の DB が変わらないことを確かめた。

## 7. そのほかのコマンドラインの道具

ブラウザーから開くと 404 を返す。

| 道具 | 内容 |
|---|---|
| `php app/bin/seed_template.php [--dept-a=<課ID>] [--dept-b=<課ID>]` | 初期の様式を登録する。共通項目（案件、担当内容、作業フェーズ、進捗、進捗の補足（表示の条件あり）、案件の継続見込み、終了予定、人員の動き、人員の動きの詳細（限定））は常に、課別項目は課の ID を渡したときだけ（A課 3 項目、B課 1 項目）。同じコードがあれば飛ばす |
| `php app/bin/create_user.php --login=<ID> --name=<表示名> (--admin ｜ [--dept=<課名>] [--reviewer｜--final])`（管理者に課・確認者は付けない。K-096） | 利用者を作る（最初の管理者など）。課がなければ作る。12 文字の仮のパスワードを一度だけ出し、`must_change_password = 1` にする |
| `php app/bin/rotate_key.php [--dry-run] [--db=<DB>]` | 暗号化の鍵の入れ替え（共通編 §8.2.1。メンテナンス中だけ） |

### 予備のコードの確認・凍結など（K-075。G-14 §6.11）

| 表・列 | 内容 |
|---|---|
| `user_backup_codes.code_enc` | 予備のコードの暗号文（古いコードは NULL。予備のコードが 1 回限りだった前の版で使ったものも NULL） |
| `users.frozen_at`・`users.is_credential_reset` | 凍結した日時・総入れ替えの途中 |
| `security_notices` | 本人への知らせ（種類・操作した人の ID・名前・役割・理由・「心当たりがない」を押した日時） |
| `user_recovery_codes` | 復旧コードのハッシュ・期限・使った日時・発行の知らせ |
| `user_blocked_passwords` | 使えないパスワードのハッシュ |
| `account_freezes` | 凍結（本人・もとの知らせ・操作した人・ログインを止めたか・再初期化した日時と人） |
| `users.was_admin_deputy_lead` | 一度でも補佐（開発担当）になった印（トリガー `tr_users_was_lead_*` で付き、外れない） |
| `lead_recovery_requests` | 補佐（開発担当）の復旧の申請（対象・申請した管理者の名前と役割・理由・仮のパスワードの前半の暗号文・状態・承認した補佐） |
| `mass_reset_requests`・`mass_credential_resets` | 総入れ替えの申請と承認・実施 |

### 管理のアカウントの点検（K-080。G-14 §6.12）

| 表・列 | 内容 |
|---|---|
| `users.personal_user_id` | 管理のアカウント（管理者・補佐）の本人のふだんのアカウント。一意（`ux_users_personal_user`。NULL は除く） |
| `admin_account_notices` | ふだんのアカウントへの知らせ（管理のアカウント・ふだんのアカウント・種類 `login`／`link`／`unlink`・端末か操作した人と理由・「心当たりがある」と「心当たりがない」を押した日時） |
| `admin_account_checks` | 点検の依頼（管理のアカウント・ふだんのアカウント・出した人（NULL はシステム）の名前と役割・点検する期間の始まり・状態 `pending`／`ok`／`reported`／`cancelled`・答えた日時） |
| `security_notices.kind` の `admin_report` | ふだんのアカウントから「心当たりがない」と知らせて凍結した。種類を足すため、`migrate.php` が表を作り直す（`schema_widen_security_notice_kinds()`。`codes_issue` だけがある形からも作り直す） |

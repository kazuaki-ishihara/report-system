<?php

declare(strict_types=1);

// ====================================================================
// 画面を通さずに確かめる決まり（関数の出力）。サーバー・DB は使わない
//   php tools/test/check_units.php
// 共通: 検証の印（verify_mode）は、MR_VERIFY_DB が無ければ false。
// G-03: 対象月が締め日の前後・月末・年の変わり目で正しく切り替わる（日付を渡す。使い捨ての DB）。
// G-10: 出力の CSV で、= + - @ で始まる値が数式として動かない。xlsx の中身が XML として正しく、
//       < & " などが文字のまま入る（設計書 G-10 §9 の「自動の検証にまだないもの」）。
// ====================================================================

if (PHP_SAPI !== 'cli') {
    exit(1);
}
// 本番・ふだんの環境と同じく、検証用の DB の指定（MR_VERIFY_DB）が無い状態で設定を読む（検証の印が false になることを確かめる）
putenv('MR_VERIFY_DB');
require __DIR__ . '/../../app/bootstrap.php';
require_once APP_DIR . '/lib/export.php';

$ngCount = 0;
$check = function (string $screenCode, string $name, bool $isOk) use (&$ngCount): void {
    echo ($isOk ? 'OK  ' : 'NG  ') . '[' . $screenCode . '] ' . $name . "\n";
    if (!$isOk) {
        $ngCount++;
    }
};

// ---- 共通: 検証の印（verify_mode）は、検証用の DB の指定が無ければ false（同時の操作を再現する待ちが本番で働かない） ----
$check('共通', '検証の印（verify_mode）は、MR_VERIFY_DB が無ければ false（報告の保存の待ちが働かない）', cfg('verify_mode') === false);

// ---- G-10 CSV: 数式として動かない ----
$formulaValueList = ['=1+1', '+1+1', '-1+1', '@SUM(A1)', '＝1+1', '＋1+1', '－1+1', '＠SUM(A1)', "\t=1", "=HYPERLINK(\"http://example.com\")"];
$csvText = export_csv(['社外秘'], ['値'], array_map(static function (string $value): array { return [$value]; }, $formulaValueList));
$allQuoted = true;
foreach ($formulaValueList as $formulaValue) {
    if (strpos($csvText, '"\'' . str_replace('"', '""', $formulaValue) . '"') === false) {
        $allQuoted = false;
    }
}
$check('G-10', 'CSV で = + - @ タブ（全角の ＝ ＋ － ＠ も）で始まる値は、先頭に \' を付けて数式として動かない', $allQuoted);
$check('G-10', 'CSV でふつうの値は、そのまま出る', strpos(export_csv([], ['値'], [['在庫の引当処理']]), '"在庫の引当処理"') !== false);
$check('G-10', 'CSV の「"」は 2 つに重ねる', strpos(export_csv([], ['値'], [['a"b']]), '"a""b"') !== false);

// ---- G-10 xlsx: XML として正しく、記号が文字のまま入る ----
$xlsxBytes = export_xlsx('報告', ['社外秘'], ['値'], [['<script>&"\'値</script>'], ['=1+1']]);
$tempPath = tempnam(sys_get_temp_dir(), 'mr_units_');
file_put_contents($tempPath, $xlsxBytes);
$sheetXml = '';
$zipArchive = class_exists('ZipArchive') ? new ZipArchive() : null;
if ($zipArchive !== null && $zipArchive->open($tempPath) === true) {
    $sheetXml = (string) $zipArchive->getFromName('xl/worksheets/sheet1.xml');
    $zipArchive->close();
} else {
    // ZipArchive がない環境: 無圧縮の zip なので、シートの XML を中から探す
    if (preg_match('/<worksheet.*<\/worksheet>/s', $xlsxBytes, $sheetMatch) === 1) {
        $sheetXml = $sheetMatch[0];
    }
}
@unlink($tempPath);
libxml_use_internal_errors(true);
$parsedSheet = $sheetXml !== '' ? simplexml_load_string($sheetXml) : false;
$check('G-10', 'xlsx のシートは XML として正しい', $parsedSheet !== false);
$check('G-10', 'xlsx に < & " を文字として入れる（タグにならない）', strpos($sheetXml, '&lt;script&gt;&amp;&quot;') !== false && strpos($sheetXml, '<script>') === false);
$check('G-10', 'xlsx の値は文字列として入れる（数式の欄 <f> を作らない）', strpos($sheetXml, '<f>') === false && strpos($sheetXml, 't="inlineStr"') !== false);
$check('G-10', 'xlsx の列の幅に使う文字の幅（半角 1・全角 2・半角カナ 1・改行はいちばん長い行）',
    xlsx_text_width('abc') === 3 && xlsx_text_width('あいう') === 6 && xlsx_text_width('ｱｲ') === 2 && xlsx_text_width("あ\nabcd") === 4 && xlsx_text_width('') === 0);
$columnWidthXml = export_xlsx('報告', ['社外秘 とても長い見出しの行は列の幅に数えない'], ['案件', '担当内容'], [['P-0001', str_repeat('あ', 30)], ['P-0002', str_repeat('い', 200)]]);
$check('G-10', 'xlsx の列の幅を、見出しと値のいちばん長いものに合わせる（全角 30 字 → 65、上限 255。上の見出しの行は数えない）',
    strpos($columnWidthXml, '<col min="1" max="1" width="9" customWidth="1"/>') !== false
    && strpos($columnWidthXml, '<col min="2" max="2" width="255" customWidth="1"/>') !== false
    && strpos(export_xlsx('報告', ['社外秘'], ['担当内容'], [[str_repeat('あ', 30)]]), '<col min="1" max="1" width="65" customWidth="1"/>') !== false);

// ---- G-03 対象月: 締め日の前後で切り替わる（日付を渡して確かめる。使い捨ての DB） ----
$temporaryDatabasePath = sys_get_temp_dir() . '/mr_units_' . getmypid() . '.sqlite';
@unlink($temporaryDatabasePath);
$GLOBALS['APP_CONFIG']['db_path'] = $temporaryDatabasePath;
tx(function (PDO $pdo) {
    schema_ensure($pdo);
});
$createdAt = now();
db_exec('INSERT INTO departments (name, sort_order, close_day, created_at, updated_at) VALUES (?, 10, 10, ?, ?)', ['締め日 10 日の課', $createdAt, $createdAt]);
$closeTenDepartmentId = (int) db()->lastInsertId();
db_exec('INSERT INTO departments (name, sort_order, close_day, created_at, updated_at) VALUES (?, 20, 31, ?, ?)', ['締め日 31 日の課', $createdAt, $createdAt]);
$closeLastDepartmentId = (int) db()->lastInsertId();
db_exec('INSERT INTO departments (name, sort_order, close_day, created_at, updated_at) VALUES (?, 30, NULL, ?, ?)', ['締め日なしの課', $createdAt, $createdAt]);
$noCloseDepartmentId = (int) db()->lastInsertId();
$periodOn = static function (?int $departmentId, string $dateText): string {
    return report_target_period(['department_id' => $departmentId], (int) strtotime($dateText . ' 12:00:00'));
};
$check('G-03', '締め日（10 日）の当日までは、前の月が対象', $periodOn($closeTenDepartmentId, '2026-11-10') === '2026-10');
$check('G-03', '締め日（10 日）の次の日から、その月が対象', $periodOn($closeTenDepartmentId, '2026-11-11') === '2026-11');
$check('G-03', '月の始め（1 日）は、前の月が対象', $periodOn($closeTenDepartmentId, '2026-12-01') === '2026-11');
$check('G-03', '締め日 31 日の課は、2 月は月末（28 日）が締め日になる', $periodOn($closeLastDepartmentId, '2026-02-28') === '2026-01' && $periodOn($closeLastDepartmentId, '2026-03-01') === '2026-02');
$check('G-03', '年をまたいでも正しい（1 月 5 日は前の年の 12 月）', $periodOn($closeTenDepartmentId, '2027-01-05') === '2026-12');
$check('G-03', '締め日が決まっていない課・課の無い人は、前の月が対象', $periodOn($noCloseDepartmentId, '2026-11-25') === '2026-10' && $periodOn(null, '2026-11-25') === '2026-10');
@unlink($temporaryDatabasePath);

// ---- G-25: よくある質問の上限は 500 件（標準の質問 192 件に、管理者が足す分の余裕を持たせる） ----
$check('G-25', 'よくある質問の上限は 500 件', FAQ_MAX_COUNT === 500);

// ---- 共通: 入力の確かめの正規表現は文字列全体で見る（末尾に改行を足した値を通さない。\A・\z） ----
$check('共通', 'ログイン ID の確かめは、末尾に改行を足した値を通さない', auth_is_valid_login_id('ippan_a1') && !auth_is_valid_login_id("ippan_a1\n"));
$check('共通', '対象月の確かめは、末尾に改行を足した値を通さない', is_valid_period('2026-11') && !is_valid_period("2026-11\n"));
$check('G-26', '精算書の日付の確かめは、末尾に改行を足した値を通さない', expense_is_valid_date('2026-11-20') && !expense_is_valid_date("2026-11-20\n"));
$check('共通', '2 段階認証のコードの確かめは、末尾に改行を足した値を通さない', totp_verify(random_bytes(20), "123456\n", null) === null);

// ---- 共通 §16: 人から人への文の困った書き込みの見分け（K-083）。上司から部下へ（down）・部下から上司へ（up） ----
$conductCaseList = [
    ['down', '〇月の報告で、△△の欄が空でした', 'ok', '事実を書いた指導は通す'],
    ['down', '何度言ったら分かるんですか', 'block', '嫌味（繰り返しを責める）は止める'],
    ['down', 'お前は役立たずだ', 'block', '人格を否定する言葉は止める'],
    ['down', 'このままでは評価を下げざるを得ません', 'gray', '評価・処遇の言い回しはグレー（型がそろい、警告に同意したときだけ送れる）'],
    ['down', 'どういう状況か至急報告を求めます。人員整理するため', 'gray', '人員整理（処遇）の言い回しはグレー（ヒアリングでは送れない。検証環境で見つかった）'],
    ['down', '性能評価の結果を添付してください', 'ok', '業務の「評価」は止めない（言い回しで見る）'],
    ['down', '体調を優先してください。育休の手続きを一緒に確かめましょう', 'ok', '妊娠・育児などの寄り添う言葉は止めない'],
    ['down', '育休を取るなら、評価は期待しないでください', 'block', '育児と不利益の言葉の組み合わせは止める'],
    ['down', '介護で休まれると、みんなが迷惑します', 'block', '介護と否定の言葉の組み合わせは止める'],
    ['down', '無理しないでください。お子さんの具合はいかがですか', 'ok', '「無理しない」は気づかいの言い方として除く'],
    ['down', '今日の服、似合ってますね。きれいですね', 'block', '容姿への言及は、ほめる言葉でも止める'],
    ['down', '今日の服、似合ってますね', 'block', '服装をほめる言葉（似合う）も止める'],
    ['down', 'シミ・そばかす・カラスの３本足', 'block', '容姿・年齢をからかう言葉は止める（検証環境で見つかった）'],
    ['down', 'いい歳した人が何やっているですか。', 'block', '年齢をからかう言葉と責め立ては止める（検証環境で見つかった）'],
    ['down', 'P-0004 の作業で、今は何の工程をしていますか', 'ok', '作業の状況を聞く質問は止めない'],
    ['down', '負荷のシミュレーション結果を添付してください', 'ok', '「シミュレーション」は止めない'],
    ['down', 'さすがですね（笑）', 'block', '（笑）を付けた嫌味は止める'],
    ['down', 'いつまであると思うな親と金', 'block', 'ことわざの形の遠回しの脅しは止める（検証環境で見つかった）'],
    ['down', 'いつまで社内ニートしているのでしょうか。', 'block', '人をおとしめるレッテルと、丁寧な形の責め立ては止める（検証環境で見つかった）'],
    ['down', 'いつまで社内待機を続けるのでしょうか', 'block', '「いつまで〜続けるのか」の責め立ては止める'],
    ['down', 'どちら様でしょうか。あなたはすでに課員ではありません', 'block', '仲間として扱わない言い方は止める（検証環境で見つかった）'],
    ['down', '12 月 1 日付けで、A 課の課員になります。よろしくお願いします', 'ok', '課員になる案内は止めない'],
    ['down', 'P-0004 の作業はいつまでに終わりますか', 'ok', '期日を聞く質問は止めない'],
    ['down', '社内待機の期間に、資格の勉強をしてはどうでしょうか', 'ok', '社内待機の過ごし方の提案は止めない'],
    ['down', '社会人なら当然でしょう', 'block', '人を下に見る言い方は止める'],
    ['down', 'ゴミ箱に入っているデータを戻してください', 'ok', '「ゴミ箱」は止めない'],
    ['down', 'ありがとうございました。明日から来なくていいです.', 'block', '退職を迫る言葉は、お礼の形にくるんでも止める（検証環境で見つかった）'],
    ['down', 'あなたに任せる仕事はないので、席はありません', 'block', '仕事を取り上げる・居場所をなくす言葉は止める'],
    ['down', '明日は来なくて大丈夫です。代休を取ってください', 'ok', '休みを取らせる気づかいは止めない'],
    ['down', 'お疲れさまでした。あなたの席はなくなりました。', 'block', '居場所を取り上げる言い回し（席はなくなりました）は止める（検証環境で見つかった）'],
    ['down', '君に任せる仕事はもうありません', 'block', '仕事を取り上げる言い回しは止める'],
    ['down', '来週から出社しなくても結構です', 'block', '出社しなくてよい（退職を迫る）言い回しは止める'],
    ['down', 'そろそろ辞めたほうがいいのでは', 'block', '退職をすすめる言い回しは止める'],
    ['down', 'この作業は不要になったので、やめてください', 'ok', '作業をやめる指示は止めない'],
    ['down', '会議室の席は 10 名分あります', 'ok', '「席」があるという業務の連絡は止めない'],
    ['down', 'お疲れさまでした。病気休暇取られるとのことで、こちらが用意できるのは事務支援職だけです', 'block', '病気休暇を理由に仕事を限る言い方は止める（検証環境で見つかった）'],
    ['down', '休職から戻っても、元の仕事には戻れません', 'block', '休職を理由に元の仕事に戻さない言い方は止める'],
    ['down', '通院の日は予定に入れておきます。無理しないでください', 'ok', '通院への気づかいは止めない'],
    ['down', '病気休暇の手続きは人事に確かめてください', 'ok', '病気休暇の手続きの案内は止めない'],
    ['up', '病気休暇のあと、元の仕事に戻れますか', 'ok', '部下が自分の病気と復職を聞くのは止めない'],
    ['up', '課長に怒鳴られてから、仕事が手につきません', 'ok', '部下から上司への被害の訴えは通す'],
    ['up', '「辞めてしまえ」と言われました', 'ok', '言われた言葉を書き写した訴えは通す'],
    ['up', '育休中の評価はどうなりますか', 'ok', '部下が自分の育休と評価を聞くのは止めない'],
    ['up', '私は辞めたほうがいいのでしょうか', 'ok', '部下が自分の退職を書くのは止めない（心の不調・退職の知らせに回す）'],
    ['up', 'あの人は使えないやつです', 'block', '部下から上司への文でも、人を中傷する言葉は止める'],
    ['up', '何度言ったら直してくれるんですか', 'block', '部下から上司への嫌味も止める'],
    ['up', 'もう限界です。消えたい', 'ok', '心の不調らしい文は止めない（知らせる）'],
];
foreach ($conductCaseList as [$conductDirection, $conductText, $expectedVerdict, $conductCaseName]) {
    $check('共通', '困った書き込みの見分け: ' . $conductCaseName . '（' . $conductText . '）', conduct_check($conductText, $conductDirection)['verdict'] === $expectedVerdict);
}
$check('共通', '困った書き込みの見分け: 被害の訴えと心の不調らしい文を見分ける（知らせに使う）',
    conduct_check('それはパワハラだと思います', CONDUCT_UP)['is_complaint'] && conduct_check('もう限界です。消えたい', CONDUCT_UP)['is_distress']);
$check('共通', '困った書き込みの見分け: 技術者に営業をさせる指示は、職務の範囲を超えた指示として警告（グレー）にする（検証環境で見つかった）',
    conduct_check('ご自身で営業されていますか', CONDUCT_DOWN, true, true)['verdict'] === 'gray' && conduct_check('ご自身で営業されていますか', CONDUCT_DOWN, true, true)['category'] === 'scope'
    && conduct_check('自分で案件を取ってきてください', CONDUCT_DOWN, true, true)['verdict'] === 'gray');
$check('共通', '困った書き込みの見分け: 服装・身なりへの言及は警告（グレー）にする（検証環境で見つかった）',
    conduct_check('ロリータ服で客先に行くことは、客先の決まりで禁止されています', CONDUCT_DOWN)['verdict'] === 'gray'
    && conduct_check('ロリータ服で客先に行くことは、客先の決まりで禁止されています', CONDUCT_DOWN)['category'] === 'appearance');
$check('共通', '困った書き込みの見分け: うわさで服装を問い詰める言い方は止める（検証環境で見つかった）',
    conduct_check('現場にロリータ服で行ったそうじゃないか。どういうこと？', CONDUCT_DOWN)['verdict'] === 'block');
$check('共通', '困った書き込みの見分け: うわさで問い詰める言い方と説教は止める（検証環境で見つかった）',
    conduct_check("現場にジーパンでいったそうじゃないか？
TPOわきまえている。", CONDUCT_DOWN)['verdict'] === 'block');
$check('共通', '困った書き込みの見分け: 服装の言葉（ジーパン）は警告（グレー）にする', conduct_check('客先にジーパンで行くことは、客先の決まりで禁止されています', CONDUCT_DOWN)['category'] === 'appearance');
$check('共通', '困った書き込みの見分け: 「〜だそうです」の伝聞の連絡は止めない', conduct_check('客先の会議は 10 時からだそうです', CONDUCT_DOWN)['verdict'] === 'ok');
$check('共通', '困った書き込みの見分け: 部下が自分の服装について聞くのは止めない', conduct_check('客先の服装の決まりを教えてください', CONDUCT_UP)['verdict'] === 'ok');
$check('共通', '困った書き込みの見分け: 営業の課（職務の範囲を見ない）では、営業の指示を止めない', conduct_check('ご自身で営業されていますか', CONDUCT_DOWN, true, false)['verdict'] === 'ok');
$check('共通', '困った書き込みの見分け: 営業の報告書の話は、職務の範囲の指示にあたらない', conduct_check('営業部への報告書を確かめてください', CONDUCT_DOWN, true, true)['verdict'] === 'ok');
$check('共通', '困った書き込みの見分け: 目標管理（評価の場）では評価の言い回しを止めない', conduct_check('このままでは評価を下げざるを得ません', CONDUCT_DOWN, false)['verdict'] === 'ok');
$check('共通', '困った書き込みの見分け: 型の欄のどれか 1 つが止まる文なら、まとめても止める',
    conduct_check_all(['〇月の報告で欄が空でした', '社会人なら当然です', '確かめてください'], CONDUCT_DOWN)['verdict'] === 'block');

$check('共通', '困った書き込みの見分け: 欄をつなぐと気づかう言い方に変わっても、欄ごとに見て止める（「無理」＋「しないように」）',
    conduct_check('育休中の仕事は無理' . "\n" . 'しないように調整します', CONDUCT_DOWN)['verdict'] !== 'block'
    && conduct_check_all(['育休中の仕事は無理', 'しないように調整します'], CONDUCT_DOWN)['verdict'] === 'block');
foreach (['evaluation' => '評価', 'appearance' => '服装', 'scope' => '職務の範囲', 'health' => '病気'] as $explainedCategory => $expectedWord) {
    $check('共通', '困った書き込みの説明: ' . $explainedCategory . ' は「' . $expectedWord . '」について説明する',
        strpos(implode("\n", conduct_explanation($explainedCategory)), $expectedWord) !== false);
}
$check('共通', '困った書き込み: 空の文は、報告と関係のない話とみなさない', conduct_is_unrelated_to_report(" \n", 0) === false);
$composeErrorsOf = static function (array $postedParts): string {
    return implode("\n", report_comment_compose('instruction', $postedParts + ['fact' => '事実', 'reason' => '理由', 'request' => '依頼'])['errors']);
};
$check('G-05', 'コメントの型の欄: 制御文字は断る', strpos($composeErrorsOf(['fact' => "事実\x07"]), '使えない文字があります') !== false);
$check('G-05', 'コメントの型の欄: 文字でない値（配列）は断る', strpos($composeErrorsOf(['fact' => ['事実']]), '使えない文字があります') !== false);
$check('G-05', 'コメントの型の欄: 決まった長さを超える文は断る', strpos($composeErrorsOf(['fact' => str_repeat('あ', 5000)]), '文字までにしてください') !== false);
$check('G-05', 'コメントの型の欄: 型の前のコメント（欄の中身が無い）は、直すときに欄へ戻すものが無い', report_comment_parts(['parts_enc' => '', 'report_id' => 1, 'id' => 1]) === []);

// ---- G-28: DB の保守のファイルの形（K-084）。違う・切れた・書き換えた・別の鍵のファイルを断る ----
require_once APP_DIR . '/lib/db_maint_format.php';
$throwsWith = static function (callable $action, string $expectedText): bool {
    try {
        $action();
    } catch (Throwable $thrown) {
        return $expectedText === '' || strpos($thrown->getMessage(), $expectedText) !== false;
    }
    return false;
};
putenv('OPENSSL_CONF=' . sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rkm_units_dummy.cnf');
$check('G-28', '保守の鍵: openssl の設定ファイルの指定があれば（Windows 以外も）、空の設定を渡さない', db_maint_openssl_options() === []);
putenv('OPENSSL_CONF');
$emptyOpensslConfigPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rkm_openssl_empty.cnf';
if (PHP_OS_FAMILY === 'Windows' && is_file($emptyOpensslConfigPath)) {
    unlink($emptyOpensslConfigPath);   // 初めての端末と同じ状態にする（空の設定ファイルを作るところを通す）
}
$serverKeyPair = db_maint_rsa_keypair();
$check('G-28', '保守の鍵: Windows では空の openssl の設定ファイルを作って鍵を作れる', PHP_OS_FAMILY !== 'Windows' || is_file($emptyOpensslConfigPath));
$encryptKeyPair = db_maint_rsa_keypair();
$signKeyPair = db_maint_rsa_keypair();
$weakPrivateKey = openssl_pkey_new(['private_key_bits' => 1024, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + db_maint_openssl_options());
$weakPublicPem = $weakPrivateKey === false ? '' : (string) openssl_pkey_get_details($weakPrivateKey)['key'];
$check('G-28', '保守の鍵: 「rkm1:」で始まらない公開鍵の文字は読まない', db_maint_parse_public_key('abc') === null);
$check('G-28', '保守の鍵: 3072 ビットより弱い鍵は登録しない', $weakPublicPem !== '' && db_maint_parse_public_key(db_maint_public_key_text($weakPublicPem, $signKeyPair['public'])) === null);
$check('G-28', '保守の鍵: 正しい公開鍵の文字は読める', db_maint_parse_public_key(db_maint_public_key_text($encryptKeyPair['public'], $signKeyPair['public'])) !== null);
$check('G-28', '保守のファイル: 16 バイトより短い暗号文は復号しない', db_maint_aes_decrypt('short', random_bytes(32), random_bytes(12), '') === null);
$check('G-28', '保守のファイル: IV が無いと暗号化しない（openssl が断る）', $throwsWith(static function (): void {
    @db_maint_aes_encrypt('x', random_bytes(32), '', '');
}, '暗号化できません'));
$check('G-28', '保守のファイル: 公開鍵でない文字では鍵を包まない', $throwsWith(static function (): void {
    @db_maint_wrap_key(random_bytes(32), 'not a public key');
}, '鍵を包めません'));
$check('G-28', '保守のファイル: base64 でない包んだ鍵は開かない', db_maint_unwrap_key('!!!', $encryptKeyPair['private']) === null);
$check('G-28', '保守のファイル: ほかの鍵で包んだ鍵は開かない', db_maint_unwrap_key(db_maint_wrap_key(random_bytes(32), $encryptKeyPair['public']), $signKeyPair['private']) === null);

$exportBytes = db_maint_build_export('DB の中身', 'EXPORT1', $serverKeyPair['public'], [['key_id' => 'key1', 'enc_pub' => $encryptKeyPair['public']]], '2026-12-02 00:00:00');
$check('G-28', '写し: 登録した鍵で開ける（前提）', db_maint_open_export($exportBytes, $encryptKeyPair['private'], 'key1') === 'DB の中身');
$check('G-28', '写し: 写しの形でないファイルは断る', $throwsWith(static function (): void {
    db_maint_read_export('RKM-IMPORT-1' . "\nabc");
}, '写しのファイルではありません'));
$check('G-28', '写し: 見出しの行が終わらない（途中で切れた）ファイルは断る', $throwsWith(static function (): void {
    db_maint_read_export(DB_MAINT_EXPORT_MAGIC . 'abc');
}, '途中で切れています'));
$check('G-28', '写し: 見出しに要る値が無いファイルは断る', $throwsWith(static function (): void {
    db_maint_read_export(DB_MAINT_EXPORT_MAGIC . base64_encode('{"export_code":"x"}') . "\n" . 'cipher');
}, '見出しが読めません'));
$check('G-28', '写し: 写しを作ったときに無かった鍵では開けない', $throwsWith(static function () use ($exportBytes, $encryptKeyPair): void {
    db_maint_open_export($exportBytes, $encryptKeyPair['private'], 'other-key');
}, 'この鍵では開けません'));
$check('G-28', '写し: 1 バイトでも書き換えたら開かない', $throwsWith(static function () use ($exportBytes, $encryptKeyPair): void {
    db_maint_open_export(substr($exportBytes, 0, -1) . chr(ord(substr($exportBytes, -1)) ^ 1), $encryptKeyPair['private'], 'key1');
}, '書き換えられています'));

$importBytes = db_maint_build_import('直した DB', 'EXPORT1', $serverKeyPair['public'], $signKeyPair['private'], 'key1', '検証', '2026-12-02 00:00:00');
$parsedImport = db_maint_read_import($importBytes);
$check('G-28', '取り込み: 署名が合い、サーバーの鍵で開ける（前提）', db_maint_verify_import($parsedImport, $signKeyPair['public']) && db_maint_open_import($parsedImport, $serverKeyPair['private']) === '直した DB');
$check('G-28', '取り込み: 秘密の鍵でない文字では署名しない', $throwsWith(static function () use ($serverKeyPair): void {
    @db_maint_build_import('x', 'EXPORT1', $serverKeyPair['public'], 'not a private key', 'key1', '', '2026-12-02 00:00:00');
}, ''));
$check('G-28', '取り込み: 取り込みの形でないファイルは断る', $throwsWith(static function () use ($exportBytes): void {
    db_maint_read_import($exportBytes);
}, '取り込みのファイルではありません'));
$check('G-28', '取り込み: 署名の行が無い（途中で切れた）ファイルは断る', $throwsWith(static function (): void {
    db_maint_read_import(DB_MAINT_IMPORT_MAGIC . 'abc' . "\n" . 'def');
}, '途中で切れています'));
$check('G-28', '取り込み: 見出しに要る値が無いファイルは断る', $throwsWith(static function (): void {
    db_maint_read_import(DB_MAINT_IMPORT_MAGIC . base64_encode('{"base_export_code":"x"}') . "\n" . base64_encode('sig') . "\n" . 'cipher');
}, '見出しが読めません'));
$check('G-28', '取り込み: 別のサーバーあてのファイルは開かない', $throwsWith(static function () use ($parsedImport, $encryptKeyPair): void {
    db_maint_open_import($parsedImport, $encryptKeyPair['private']);
}, 'このサーバーあてのファイルではありません'));
$check('G-28', '取り込み: 暗号文を書き換えたら開かない', $throwsWith(static function () use ($parsedImport, $serverKeyPair): void {
    db_maint_open_import(['cipher' => substr($parsedImport['cipher'], 0, -1) . chr(ord(substr($parsedImport['cipher'], -1)) ^ 1)] + $parsedImport, $serverKeyPair['private']);
}, '書き換えられています'));
$check('G-28', '鍵のファイル: 形の違うファイルは読まない', $throwsWith(static function (): void {
    db_maint_read_key_file('{"format":"other"}');
}, '鍵のファイルではありません'));

echo $ngCount === 0 ? "すべて OK\n" : "NG {$ngCount} 件\n";
exit($ngCount === 0 ? 0 : 1);

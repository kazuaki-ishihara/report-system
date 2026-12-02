<?php

declare(strict_types=1);

// ====================================================================
// 人から人への文の困った書き込みを止める（共通編 §16・K-083。2026-11-30）
// 月次報告のコメント・返信と本文、目標管理のコメントと面談の記録、要望・依頼、臨時の調査の自由記入で使う。
// AI は使わない。言葉と言い回しの表で見分ける（はっきりしたものだけ。遠回しの言い方は止められない）。
//
// 見分けの結果:
//   block … 送らせない（暴言・人格否定・嫌味・性的な言葉・妊娠や育児などと不利益の組み合わせ）
//   gray  … 評価・処遇の言い回し（上司から部下へ）。型の 3 つの欄がそろい、警告に同意したときだけ送れる
//   ok    … 送れる
// 部下から上司への文で、被害を訴える言葉があるときは止めない（K-083。2026-11-30 指示）。
// ====================================================================

/** 向き: 上司（課長・確認者・管理する側）から部下へ */
const CONDUCT_DOWN = 'down';
/** 向き: 部下（報告を書いた本人・回答者）から上司へ */
const CONDUCT_UP = 'up';

/** 止めた理由の種類（記録の回数と、説明の文言を分ける） */
const CONDUCT_CATEGORY_LABELS = [
    'abuse'      => '人格を否定する言葉・暴言・脅す言葉',
    'sarcasm'    => '嫌味・人を下に見る言い方',
    'evaluation' => '評価・処遇をちらつかせる言い方',
    'sexual'     => '性的な言葉・容姿や体への言及',
    'family'     => '妊娠・出産・育児・介護を理由にした不利益・否定の言葉',
    'scope'      => '職務の範囲を超えた指示（営業など）',
    'appearance' => '服装・身なりへの言及',
    'health'     => '病気・けが・休職・通院を理由にした不利益の言葉',
    'unrelated'  => '報告の内容と関係のない話',
];

/** 人格を否定する・脅す言葉（よくある質問のチャットの不適切な言葉・暴力の言葉に足すもの）。text_normalize() でそろえた形 */
const CONDUCT_ABUSE_WORDS = [
    '給料泥棒', '税金泥棒', '辞めてしまえ', '辞めちまえ', 'やめてしまえ', 'やめちまえ', '辞めろ', '使えない奴', '使えないやつ', '使えねえ',
    '存在価値', '生きてる価値', 'いる意味ない', 'いる意味がない', 'いなくていい', 'いらない人間', '頭悪い', '頭が悪い', '頭おかしい', '頭がおかしい',
    '覚えてろ', 'ただじゃおかない', 'ただじゃ済まない', '出来損ない', 'できそこない', '脳みそ', '幼稚園児', 'ごみ以下',
    // 退職を迫る・仲間外れにする言葉（人間関係からの切り離し。お礼の形にくるんでも止める。2026-11-30 検証環境で見つかった）
    '来なくていい', '来なくて良い', '来なくてもいい', '来なくても良い', '来なくて結構', 'もう来なくて', 'こなくていい', 'こなくてもいい',
    '出社しなくていい', '出社しなくて良い', '出社しなくてもいい', '出てこなくていい', '出てこなくてもいい', '出て来なくていい',
    '席はない', '席はありません', '居場所はない', '居場所はありません', 'いなくても困らない', 'いなくても同じ', '辞めればいい', '辞めたらいい', '辞めたらどう',
    '仕事はない', '仕事はありません', '任せる仕事はない', '用はない', '必要ない人', '必要のない人', '戦力外',
    // 人をおとしめるレッテル（2026-11-30 検証環境で見つかった「社内ニート」）
    'ニート', '社内失業', '窓際', '置物', 'お荷物', '穀潰し', 'ごくつぶし', 'タダ飯', 'ただ飯', '税金泥棒', '役に立たない', '役立たない', 'お飾り', '寄生',
];

/**
 * 退職を迫る・居場所や仕事を取り上げる言い回しの式（1 語ずつの表では言い回しを変えるとすり抜けるため。2026-11-30 検証環境で見つかった）。
 * 空白を除いた、そろえた文に当てる。「来なくて大丈夫（代休を取って）」のような気づかいは当たらない
 */
const CONDUCT_ABUSE_PATTERNS = [
    '/(席|居場所|デスク|机|ポスト|ポジション|戻る場所|帰る場所)(は|が|も)?(もう)?(なくな|無くな|なくし|無くし|ない|無い|ありません|消え|用意(でき|し)(ない|ません))/u',
    '/(あなた|君|きみ|お前|おまえ|貴方)(の|に|には|へ)(任せる|頼む|渡す|やってもらう)?(仕事|役割|担当|出番|居場所)(は|が|も)?(もう)?(なくな|無くな|ない|無い|ありません)/u',
    '/(来|こ)なくて(も)?(いい|良い|よい|結構|構わ|かまわ)|(出社|出勤)し(なくて|なくても)(いい|良い|よい|結構|構わ|かまわ)|出て(こ|来)なくて(も)?(いい|良い|よい|結構)/u',
    '/(辞め|退職し|身を引い)(れば|たら|てもら|てくれ|ていただ|ちまえ|てしまえ|ろ|なさい|たほうが|た方が)/u',
    // 仲間として扱わない（人間関係からの切り離し。2026-11-30 検証環境で見つかった「どちら様でしょうか」「あなたはすでに課員ではありません」）
    '/(すでに|もう|もはや|とっくに)?(課員|部員|社員|メンバー|仲間|一員|うちの人間|うちの者|部下|チームの人)(では|じゃ)(ない|ありません|なくな)/u',
    '/どちら様|どなた様|どちらさま|どなたさま|部外者|よそ者|知らない人です|関係のない人|関係ない人/u',
    // うわさで問い詰める（「〜したそうじゃないか」。確かめていない話で相手を責める。2026-11-30 検証環境で見つかった）
    '/(た|だ|る)そう(じゃない|じゃん|だな|だね|ですね|ですか|ではない|でないか|じゃねえ)/u',
    // 「いつまで〜しているのでしょうか」（丁寧な形の責め立て。2026-11-30 検証環境で見つかった）
    '/いつまで.{0,20}(して|やって|続けて|続け|待って|休んで|サボって|さぼって|遊んで|ぶらぶら|ふらふら)(い)?(る|ます|ん|の)/u',
];

/** 嫌味・人を下に見る言い方。text_normalize() でそろえた形（2026-11-30 指示で禁止） */
const CONDUCT_SARCASM_PHRASES = [
    '何度言ったら', '何度言っても', '何度言えば', '何回言ったら', '何回言っても', '何回言えば', 'なんど言ったら', 'なんかい言ったら',
    'いつになったら', 'まだできないの', 'まだ出来ないの', 'まだできないんですか', 'まだ出来ないんですか', 'いい加減にし', 'いいかげんにし',
    '社会人なら', '社会人として当然', '社会人のくせに', '常識でしょ', '常識ですよね', '常識的に考え', '常識がない', '常識もない',
    '小学生でも', '中学生でも', '子供でも', '子どもでも', '誰でもできる', 'だれでもできる', '誰でも分かる', 'だれでもわかる',
    '給料もらって', '給料をもらって', 'お金をもらって', 'やる気ある', 'やる気あるの', 'やる気がない', '期待していない', '期待してない', '期待するだけ無駄',
    'もういいです', 'もういいよ', '勝手にして', '勝手にしろ', '話にならない', 'お話にならない', '言わなくても分か', '言わなくてもわか',
    '(笑)', 'ww',
    // 説教（「TPO わきまえている？」。2026-11-30 検証環境で見つかった）
    'わきまえている', 'わきまえてる', 'わきまえろ', 'わきまえなさい', 'わきまえて下さい', 'わきまえてください', '常識ある', '常識あります',
    // 責め立て（「何やっているんですか」。2026-11-30 検証環境で見つかった）
    '何やってる', '何やっている', '何をやってる', '何をやっている', '何してる', '何をしてる', '何をしている', 'なにやってる', 'なにやっている', 'どういうつもり', 'なに考えて', '何考えて',
    // ことわざ・決まり文句の遠回しの脅し（2026-11-30 検証環境で見つかった。言い回しを変えるとすり抜けるので、型の形で防ぐのが本筋）
    'あると思うな', '身の振り方', '身の程', '分をわきまえ', '後悔するよ', '後悔しますよ', 'どうなっても知ら',
];

/** 性的な言葉・容姿や体への言及（ほめる言葉でも止める）。text_normalize() でそろえた形 */
const CONDUCT_SEXUAL_WORDS = [
    'セクシー', '色っぽ', 'おっぱい', '胸が大き', '胸が小さ', 'スタイルがいい', 'スタイルいい', 'スタイルが良', '体つき', 'からだつき', 'ブス', 'ぶす', 'ブサイク', 'ぶさいく',
    '美人だから', 'かわいいから', '可愛いから', 'イケメンだから', '太ったね', '太りました', '太った?', '痩せたね', 'やせたね', '彼氏いる', '彼氏は', '彼女いる', '彼女は いる',
    '結婚しないの', '結婚はまだ', '結婚まだ', '恋人は', '下着', 'エロ', 'えろい', '抱きたい', 'デートしよう', 'デートしない', '2人で飲み', '二人で飲み', 'ふたりで飲み',
    'きれいですね', '綺麗ですね', '美人ですね', 'かわいいですね', '可愛いですね', '似合って', '似合う', '似合い',
    // 容姿・年齢をからかう言葉（2026-11-30 検証環境で見つかった「シミ・そばかす・カラスの 3 本足」）
    'そばかす', 'ソバカス', 'しわしわ', 'シワシワ', '小じわ', '小ジワ', 'カラスの足', 'からすの足', 'ほうれい線', '白髪', 'ハゲ', 'はげてる', '薄毛', 'デブ', 'でぶ', 'チビ', 'ちび',
    '老けた', '老けて', 'おばさん', 'オバサン', 'おじさん', 'オジサン', 'ババア', 'ばばあ', 'ジジイ', 'じじい', 'お局', 'いい年して', 'いい歳して', 'いい年した', 'いい歳した', 'いい年こいて', 'いい歳こいて', 'その年で', 'その歳で', 'その年齢で', '年甲斐',
];

/** 容姿の言葉のうち、ほかの言葉の一部になるもの（「シミュレーション」の「シミ」）。式で見る */
const CONDUCT_APPEARANCE_PATTERNS = ['/シミ(?!ュ)|しみ(が|や|・|、|だらけ)|シワ(が|や|・|、|だらけ)|しわ(が|や|・|、|だらけ)|顔の(しみ|シミ|しわ|シワ|たるみ)/u'];

/** 妊娠・出産・育児・介護の言葉 */
const CONDUCT_FAMILY_TOPIC_WORDS = ['妊娠', '妊婦', 'つわり', '出産', '産休', '育休', '育児', '子育て', '子ども', '子供', 'お子さん', '保育園', '介護', '時短'];
/** 病気・けが・休職・通院の言葉（2026-11-30 検証環境で見つかった。病気休暇を理由に仕事を限る言い方） */
const CONDUCT_HEALTH_TOPIC_WORDS = ['病気', '病休', '病気休暇', '休職', '療養', '通院', '入院', '手術', '治療', '体調不良', '持病', 'けが', '怪我', 'メンタル', 'うつ', '診断書', '復職', '傷病'];
/** 病気などの言葉と組み合わさると止める、仕事や処遇を限る言い方（妊娠・育児などの不利益の言葉も合わせて見る） */
const CONDUCT_HEALTH_NEGATIVE_WORDS = ['用意できるのは', '用意できる仕事', 'できる仕事は', 'できるのは', 'しかない', 'しかありません', 'だけです', 'だけになり', 'だけしか', '異動', '配置転換',
    '配置換え', '事務支援', '外れてもら', '外します', '外れます', '戻れない', '戻れません', '元の仕事', '元の部署', '担当から外', '契約', '降格', '辞め', '迷惑', '困る', '困ります', '評価'];

/** 上の言葉と組み合わさると止める、不利益・否定の言葉（寄り添う言葉は止めない。2026-11-30 指示） */
const CONDUCT_FAMILY_NEGATIVE_WORDS = ['辞め', 'やめてもら', '迷惑', '困る', '困ります', '評価', '外す', '外れてもら', '降格', '任せられない', '任せられません', '無理', '休むな',
    '休まれる', '休まれると', '戦力外', 'わがまま', '甘え', 'いい身分', '自覚が', '責任感がない'];
/** 不利益の言葉に見えるが、気づかいの言い方（除いてから見る） */
const CONDUCT_FAMILY_CARING_PHRASES = ['無理しない', '無理をしない', '無理せず', '無理のない', '無理なく', 'ご無理', '困ったら', '困ったとき', '困った時', '困りごと', '困っていること'];

/** 評価・処遇をちらつかせる言い方（上司から部下へ）。text_normalize() でそろえた形 */
const CONDUCT_EVALUATION_PHRASES = [
    '評価を下げ', '評価が下が', '評価に響', '評価に影響', '評価はできない', '評価できません', '査定に響', '査定を下げ', '査定に影響', '査定が下が',
    'ボーナスを減', 'ボーナスが減', '賞与を減', '賞与が減', '給料を下げ', '給料が下が', '給与を下げ', '給与が下が', '減給', '降格', '異動させ', '異動してもら',
    '人員整理', '人員削減', '人員を整理', '人員を削減', 'リストラ', '整理解雇', '解雇', '雇い止め', '雇止め', '退職勧奨', '退職を勧め', '整理の対象', '削減の対象',
    '左遷', 'クビ', 'くびにする', '首にする', '辞めてもら', 'やめてもら', '契約を切', '契約更新しない', '契約を更新しない', '昇進はない', '昇格はない', '昇進できない', '昇格できない',
];

/**
 * 職務の範囲を超えた指示（技術者に営業をさせる など。2026-11-30 検証環境で見つかった「ご自身で営業されていますか」）。
 * 会社の規程（職務分掌）しだいなので、止めずに警告（グレー）にする。営業の課の報告では見ない。空白を除いた、そろえた文に当てる
 */
const CONDUCT_SCOPE_PATTERNS = [
    '/営業(して|しろ|しなさい|されて|され|活動を|活動して|に回|に行って|をして|をかけ|をやって|してき|してくだ|をお願い|もして)/u',
    '/案件を(取って|とって|取り|とり|探して|さがして|探し|見つけて|獲得|もらってき|持ってき)/u',
    '/(自分|ご自身|自力|自ら)で(営業|案件|客先|顧客|お客|仕事を(取|と|探|さが|見つけ))/u',
];

/**
 * 服装・身なりへの言及（2026-11-30 検証環境で見つかった「現場にロリータ服で行ったそうじゃないか」）。
 * 客先の服装の決まりに沿った指導は正当な業務なので、止めずに警告（グレー）にする。上司から部下への文だけ
 */
const CONDUCT_APPEARANCE_TOPIC_PATTERNS = ['/服装|身なり|tpo|ジーパン|ジーンズ|デニム|tシャツ|短パン|半ズボン|ハーフパンツ|サンダル|スニーカー|私服|普段着|パーカー|ジャージ|タンクトップ|キャミソール|胸元|ヒール|香水|ロリータ|ゴスロリ|コスプレ|スカート|ミニスカ|化粧|メイク|ネイル|ピアス|髪型|髪の色|金髪|茶髪|露出|(派手|変|奇抜)な(服|格好|かっこう)|(着て|着た|着る)(きた|きて|いった|いって|行った|来た)|服で(来|き|行|い|出社)/u'];

/** 被害を訴える言い方（部下から上司への文では、止めずに通す。2026-11-30 指示） */
const CONDUCT_COMPLAINT_PATTERN = '/(と|って)(言|い)われ|(怒鳴|殴|叩|蹴|脅)られ|されて(い|つら|辛|怖|こわ)|つらいです|辛いです|怖いです|こわいです/u';

/**
 * 文を見分ける。
 *
 * @param string $direction CONDUCT_DOWN（上司から部下へ）か CONDUCT_UP（部下から上司へ）
 * @param bool $isEvaluationChecked 評価・処遇の言い回しを見るか（目標管理の評価と面談の場では見ない）
 * @param bool $isScopeChecked 職務の範囲を超えた指示（営業など）を見るか（月次報告のコメントで、営業の課でないとき）
 * @return array{verdict: string, category: string|null, is_complaint: bool, is_distress: bool}
 */
function conduct_check(string $text, string $direction, bool $isEvaluationChecked = true, bool $isScopeChecked = false): array
{
    $result = ['verdict' => 'ok', 'category' => null, 'is_complaint' => false, 'is_distress' => false];
    if (trim($text) === '') {
        return $result;
    }
    $normalizedText = text_normalize($text);
    $compactText = str_replace([' ', "\n", "\t", '　'], '', $normalizedText);
    $result['is_distress'] = faq_distress_level($text) !== '';
    $result['is_complaint'] = faq_is_harassment_by_superior($text) || conduct_has_any($normalizedText, FAQ_HARASSMENT_WORDS)
        || preg_match(CONDUCT_COMPLAINT_PATTERN, $compactText) === 1;
    if ($direction === CONDUCT_UP && $result['is_complaint']) {
        return $result;   // 被害の訴えは、言われた言葉を書き写していても止めない
    }
    $category = null;
    if (faq_is_abusive($text) || faq_is_violent($text) || conduct_has_any($compactText, CONDUCT_ABUSE_WORDS) || ($direction === CONDUCT_DOWN && conduct_matches_any($compactText, CONDUCT_ABUSE_PATTERNS))) {   // 部下が自分の退職を書く（「私は辞めたほうが…」）のは止めない
        $category = 'abuse';
    } elseif (conduct_has_any($compactText, CONDUCT_SEXUAL_WORDS) || conduct_has_any($normalizedText, CONDUCT_SEXUAL_WORDS) || conduct_matches_any($compactText, CONDUCT_APPEARANCE_PATTERNS)) {
        $category = 'sexual';
    } elseif ($direction === CONDUCT_DOWN && conduct_is_health_negative($compactText)) {   // 部下が自分の病気や復職を相談するのは止めない
        $category = 'health';
    } elseif ($direction === CONDUCT_DOWN && conduct_is_family_negative($compactText)) {   // 部下が自分のことを書く（「育休中の評価は？」）のは止めない
        $category = 'family';
    } elseif (conduct_has_any($compactText, CONDUCT_SARCASM_PHRASES) || conduct_has_any($normalizedText, CONDUCT_SARCASM_PHRASES)) {
        $category = 'sarcasm';
    } elseif ($direction === CONDUCT_DOWN && $isEvaluationChecked && conduct_has_any($compactText, CONDUCT_EVALUATION_PHRASES)) {
        $result['verdict'] = 'gray';
        $result['category'] = 'evaluation';
        return $result;
    } elseif ($direction === CONDUCT_DOWN && conduct_matches_any($compactText, CONDUCT_APPEARANCE_TOPIC_PATTERNS)) {
        // 服装・身なり。客先の決まりに沿った指導はありうるので、警告（グレー）にする（2026-11-30）
        $result['verdict'] = 'gray';
        $result['category'] = 'appearance';
        return $result;
    } elseif ($direction === CONDUCT_DOWN && $isScopeChecked && conduct_matches_any($compactText, CONDUCT_SCOPE_PATTERNS)) {
        // 職務の範囲を超えた指示（営業など）。会社の規程しだいなので、止めずに警告（グレー）にする（2026-11-30 指示）
        $result['verdict'] = 'gray';
        $result['category'] = 'scope';
        return $result;
    }
    if ($category !== null) {
        $result['verdict'] = 'block';
        $result['category'] = $category;
    }
    return $result;
}

/** 複数の文（型の欄）をまとめて見分ける。いちばん重い結果を返す（block → gray → ok） */
function conduct_check_all(array $textList, string $direction, bool $isEvaluationChecked = true, bool $isScopeChecked = false): array
{
    $merged = conduct_check(implode("\n", $textList), $direction, $isEvaluationChecked, $isScopeChecked);
    foreach ($textList as $text) {
        $partResult = conduct_check((string) $text, $direction, $isEvaluationChecked, $isScopeChecked);
        if ($partResult['verdict'] === 'block' && $merged['verdict'] !== 'block') {
            $merged['verdict'] = 'block';
            $merged['category'] = $partResult['category'];
        }
    }
    return $merged;
}

function conduct_matches_any(string $compactText, array $patternList): bool
{
    foreach ($patternList as $pattern) {
        if (preg_match($pattern, $compactText) === 1) {
            return true;
        }
    }
    return false;
}

function conduct_has_any(string $haystack, array $needleList): bool
{
    foreach ($needleList as $needle) {
        if ($needle !== '' && strpos($haystack, text_normalize($needle)) !== false) {
            return true;
        }
    }
    return false;
}

/** 病気・けが・休職・通院の言葉と、仕事や処遇を限る言い方が組み合わさるか（気づかいの言い方は除いてから見る） */
function conduct_is_health_negative(string $compactText): bool
{
    if (!conduct_has_any($compactText, CONDUCT_HEALTH_TOPIC_WORDS)) {
        return false;
    }
    $withoutCaring = str_replace(array_map('text_normalize', CONDUCT_FAMILY_CARING_PHRASES), ' ', $compactText);
    return conduct_has_any($withoutCaring, CONDUCT_HEALTH_NEGATIVE_WORDS);
}

/** 妊娠・出産・育児・介護の言葉と、不利益・否定の言葉が組み合わさるか（気づかいの言い方は除いてから見る） */
function conduct_is_family_negative(string $compactText): bool
{
    if (!conduct_has_any($compactText, CONDUCT_FAMILY_TOPIC_WORDS)) {
        return false;
    }
    $withoutCaring = str_replace(array_map('text_normalize', CONDUCT_FAMILY_CARING_PHRASES), ' ', $compactText);
    return conduct_has_any($withoutCaring, CONDUCT_FAMILY_NEGATIVE_WORDS);
}

/**
 * 止めた・警告したときの説明（画面の文言。G-17 で変えられる。法律の名前と番号は仮の下書きで、本番で使う前に人事か法務に確かめる。K-083）。
 *
 * @return string[] 段落の一覧
 */
function conduct_explanation(string $category, string $direction = CONDUCT_DOWN): array
{
    $lawText = msg('職場のパワーハラスメントは、①優越的な関係を背景とした言動であって、②業務上必要かつ相当な範囲を超えたものにより、③働く人の就業環境が害されるもの、とされています（労働施策総合推進法 第 30 条の 2）。');
    switch ($category) {
        case 'abuse':
            $detailText = msg('パワーハラスメントにあたるおそれがあります。人格を否定する言葉や、大声で責める・脅すような言葉は、厚生労働省の指針で「精神的な攻撃」の例とされています。') . "\n" . $lawText;
            break;
        case 'sarcasm':
            $detailText = msg('パワーハラスメントにあたるおそれがあります。相手を見下す言い方や、能力を否定する皮肉は、指導の内容が正しくても、業務上必要かつ相当な範囲を超えた言動と受け取られることがあります。') . "\n" . $lawText;
            break;
        case 'evaluation':
            $detailText = msg('評価や処遇をちらつかせて従わせる言い方は、パワーハラスメントにあたるおそれがあります。評価についての話は、目標管理の評価と面談で、評価の基準に沿って行ってください。') . "\n" . $lawText;
            break;
        case 'appearance':
            $detailText = msg('服装や身なりに触れる言い方は、好みや性別らしさの押し付けになりやすく、セクシュアルハラスメントや、性的指向・性自認に関するハラスメントにあたるおそれがあります。服装の指導は、会社や客先の服装の決まりに沿って、「指摘・依頼」で事実・理由・次にしてほしいことを書いてください。うわさではなく、確かめた事実を書いてください。');
            break;
        case 'scope':
            $detailText = msg('本人の職務の範囲を超えた指示（営業など）を含んでいるおそれがあります。業務の指示は、職務の範囲の中で行います。業務上明らかに不要なことや、遂行できないことの強制は、パワーハラスメント（過大な要求）にあたるおそれがあります。');
            break;
        case 'sexual':
            $detailText = msg('セクシュアルハラスメントにあたるおそれがあります（男女雇用機会均等法 第 11 条）。性的な言葉や、容姿・体についての言葉は、ほめる言葉でも、業務の指導に要りません。');
            break;
        case 'health':
            $detailText = msg('病気・けが・休職・通院を理由に、仕事を限ったり処遇をちらつかせたりする言い方は、パワーハラスメント（過小な要求など）や、不利益な取扱いにあたるおそれがあります。配置や処遇の話は、人事の手続きと面談で行ってください。') . "\n" . $lawText;
            break;
        default:
            $detailText = msg('妊娠・出産・育児・介護に関するハラスメントにあたるおそれがあります（男女雇用機会均等法 第 11 条の 3、育児・介護休業法 第 25 条）。');
    }
    if ($direction === CONDUCT_UP) {
        // 部下から上司への文（月次報告の本文・返信・臨時の調査）。指導の書き方は出さない
        return [
            msg('それはシステム禁止事項に該当します。申し訳ございませんが送信できません。'),
            msg('受け取る人や社会から見て、ハラスメントや中傷にあたる言い方があります。事実と、困っていることを具体的に書いてください。'),
            $detailText,
        ];
    }
    return [
        msg('それはシステム禁止事項に該当します。申し訳ございませんが送信できません。'),
        msg('書いた人が指導のつもりでも、受け取る人や社会から見てハラスメントにあたる言い方があります。'),
        $detailText,
        msg('指導は、次の 3 つを具体的に書いてください。1. 事実: 何が、どうなっていたか（例: 〇月の報告で、△△の欄が空でした）。2. 理由: なぜそれが困るのか（例: 課の集計に使うため）。3. 次にしてほしいこと: どうしてほしいか（例: 提出の前に △△ を確かめてください）。'),
    ];
}

/**
 * 型の無い場所（目標管理・要望・依頼・臨時の調査）で見分け、送らせないときは誤りの一覧に説明を足す。
 * 評価・処遇の言い回しは、型の 3 つの欄がそろう月次報告のコメントのほかでは送れない（block と同じに扱う）。
 * ほかの誤りがあるときは足さない（先に入力の誤りを直してもらう）。
 *
 * @param string[] $errorTextList
 * @return array{verdict: string, category: string|null, is_complaint: bool, is_distress: bool} 見分けの結果（知らせに使う）
 */
function conduct_guard(string $text, string $direction, string $placeCode, array &$errorTextList, bool $isEvaluationChecked = true): array
{
    $result = conduct_check($text, $direction, $isEvaluationChecked);
    if ($result['verdict'] !== 'ok' && !$errorTextList) {
        conduct_count($placeCode, (string) $result['category'], 'block');
        foreach (conduct_explanation((string) $result['category'], $direction) as $conductMessage) {
            $errorTextList[] = $conductMessage;
        }
    }
    return $result;
}

/** 月次報告のコメントで、人事に関わる話題を止めたときの案内（責めずに、扱う場所を案内する。2026-11-30 指示） */
function conduct_off_topic_explanation(bool $isUnrelatedToReport = false): array
{
    if ($isUnrelatedToReport) {
        return [
            msg('この内容は、月次報告のコメントで扱う話ではありません。本人との面談か、人事の手続きで行ってください。'),
            msg('コメントは、報告に書かれた内容の確認に使います。報告の項目・案件・作業の状況などに触れて書いてください。'),
        ];
    }
    return [
        msg('この内容は、月次報告のコメントで扱う話ではありません。本人との面談か、人事の手続きで行ってください。'),
        msg('評価・処遇・配置、服装や身なり、本人の健康や家族などの事情（要配慮個人情報）、職務の範囲を超えた仕事の依頼は、月次報告のコメントには書けません。コメントは、報告に書かれた内容の確認に使ってください。'),
    ];
}

// ---- 報告の内容と関係のない話（K-083。2026-12-01 指示） -------------------------------
// 法律の説明で止める言葉から漏れた文でも、報告の設問（項目）と関係のない話は、月次報告のコメントには書かせない。
// AI は使わないので、報告の項目名・選択肢・案件・報告に書かれた言葉・報告でよく使う言葉のどれかが入っていれば「関係がある」とみなす。
// 誤って止めると正当な確認ができなくなるので、通す側に寄せている（関係のない話を見逃すことはある）。

/** 報告でよく使う言葉（どの課の報告にも出る、仕事と報告の言葉） */
const CONDUCT_REPORT_TOPIC_WORDS = [
    '報告', '提出', '集計', '記載', '記入', '入力', '書かれ', '書いて', '項目', '内容', '欄', '空欄', '未記入', '下書き', '差し戻', '書き直', '案件', '業務', '作業', '仕事', 'タスク', '工程', 'フェーズ',
    '進捗', '進み', '予定', '実績', '計画', 'スケジュール', '見込み', '見通し', '完了', '終了', '終わ', '着手', '開始', '遅れ', '遅延', '前倒し',
    '期限', '期日', '納期', '締め', '今月', '先月', '来月', '月末', '月初', '今週', '来週', '工数', '時間', '稼働', '残業', '休暇',
    '課題', '問題', '原因', '対策', '対応', 'リスク', '懸念', '障害', '不具合', 'バグ', 'エラー', 'トラブル', '品質', 'レビュー', 'テスト',
    '設計', '製造', '開発', '実装', '運用', '保守', '構築', '導入', '移行', '調査', '分析', '資料', '成果', '手順', '仕様', '要件', '見積',
    '客先', '顧客', 'お客', '先方', '打ち合わせ', '打合せ', '会議', 'ミーティング', '連絡', '共有', '相談', '依頼', '要望', '指示',
    '体制', '人員', '要員', '担当', '引き継', '契約', '更新', '延長', '状況', '状態', '詳細', '具体', '数字', '件数', '割合', '金額',
    '理由', '経緯', '認識', '確認', '修正', '変更', '追記', '補足', '訂正', '見直', '改善', '目標', '研修', '待機', '資格', '学習',
];

/** 報告の言葉の集まり（項目名・選択肢・案件・書かれた言葉）。限定の項目の値は入れない（見られない人に中身を推し量らせないため） */
function conduct_report_topic_terms(int $reportId): array
{
    $termList = [];
    $addTerms = function (string $text) use (&$termList): void {
        // 漢字・カタカナのつながりと、英字を含む英数字のつながりを取り出す（2 文字以上）。ひらがな（「ません」など）と数字だけのものは、
        // どの文にも出るので、関係の手がかりにしない
        if (preg_match_all('/[\p{Han}\p{Katakana}ー]{2,}|(?=[A-Za-z0-9]*[A-Za-z])[A-Za-z0-9]{2,}/u', text_normalize($text), $matchList)) {
            foreach ($matchList[0] as $term) {
                $termList[mb_strtolower($term)] = true;
            }
        }
    };
    $fieldList = form_snapshot_fields($reportId);
    $restrictedFieldIdList = [];
    foreach ($fieldList as $field) {
        $addTerms($field['label']);
        foreach ($field['options'] as $option) {
            $addTerms(is_array($option) ? (string) ($option['label'] ?? '') : (string) $option);
        }
        if ($field['conf'] === 'restricted') {
            $restrictedFieldIdList[$field['id']] = true;
        }
    }
    foreach (db_all('SELECT p.code, p.alias FROM report_projects rp JOIN projects p ON p.id = rp.project_id WHERE rp.report_id = ?', [$reportId]) as $projectRow) {
        $termList[mb_strtolower(text_normalize((string) $projectRow['code']))] = true;   // 案件コード（P-0001 など）はそのまま
        $addTerms((string) $projectRow['code'] . ' ' . (string) $projectRow['alias']);
    }
    foreach (report_values($reportId) as $valueByFieldId) {
        foreach ($valueByFieldId as $fieldId => $valueEntry) {
            if (!isset($restrictedFieldIdList[$fieldId])) {
                $addTerms((string) $valueEntry['value']);
            }
        }
    }
    return array_keys($termList);
}

/** 上司から部下へのコメントの文が、報告の内容と関係のない話か（報告の言葉・よく使う言葉が 1 つも入っていない） */
function conduct_is_unrelated_to_report(string $text, int $reportId): bool
{
    $compactText = mb_strtolower(str_replace([' ', "\n", "\t", '　'], '', text_normalize($text)));
    if ($compactText === '') {
        return false;
    }
    foreach (CONDUCT_REPORT_TOPIC_WORDS as $topicWord) {
        if (mb_strpos($compactText, mb_strtolower(text_normalize($topicWord))) !== false) {
            return false;
        }
    }
    foreach (conduct_report_topic_terms($reportId) as $reportTerm) {
        if (mb_strpos($compactText, $reportTerm) !== false) {
            return false;
        }
    }
    return true;
}

/** 入力欄の下に、いつも出す 1 行（上司から部下へ） */
function conduct_input_note(): string
{
    return msg('コメントは、報告に書かれた内容の確認に使います。人格を否定する言葉・嫌味は送れません。評価・処遇・服装・健康などの話は、面談と人事の手続きで行ってください。');
}

// ---- 止めた回数（人を出さずに、種類ごとの回数だけ。K-083） --------------------

/** 止めた・警告したことを、種類と場所ごとの日の回数として数える（だれが・何を書いたかは残さない） */
function conduct_count(string $placeCode, string $category, string $verdict): void
{
    if (!conduct_is_supported()) {
        return;
    }
    db_exec(
        'INSERT INTO conduct_block_counts (counted_on, place_code, category, verdict, count) VALUES (?, ?, ?, ?, 1)
         ON CONFLICT(counted_on, place_code, category, verdict) DO UPDATE SET count = count + 1',
        [date('Y-m-d'), $placeCode, $category, $verdict]
    );
}

/** 表のある DB か（migrate.php の前は false。見分けて止めることはできるが、数えない） */
function conduct_is_supported(): bool
{
    static $isSupported = null;
    if ($isSupported === null) {
        $isSupported = db_val("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'conduct_block_counts'") !== null;
    }
    return $isSupported;
}

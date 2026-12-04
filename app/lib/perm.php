<?php

declare(strict_types=1);

// ====================================================================
// 権限の判定（詳細設計書 共通編 §10）
// ====================================================================

/** システム管理者か（補佐は含まない） */
function is_admin(array $user): bool
{
    return (int) $user['is_admin'] === 1;
}

/** システム管理者補佐か（G-14 §6.9。管理者が対応できないときの代行。個々の情報は見られない） */
function is_admin_deputy(array $user): bool
{
    return (int) ($user['is_admin_deputy'] ?? 0) === 1;
}

/**
 * 補佐（開発担当）か（K-059。補佐のうち 1 名。このシステムを作り保守する人）。
 * 管理者と同じ権限を持つ（has_admin_authority()）。ただし、心の不調・退職に関わる質問（よくある質問のチャット）は見られない（is_admin() だけ）
 */
function is_admin_deputy_lead(array $user): bool
{
    return is_admin_deputy($user) && (int) ($user['is_admin_deputy_lead'] ?? 0) === 1;
}

/**
 * 管理者の権限を持つか: 管理者と補佐（開発担当）（K-059）。
 * 運用はレンタルサーバーの契約だけで、システムの保守は開発者が行うため、補佐（開発担当）には管理者と同じ権限を与える。
 * 例外: 心の不調・退職に関わる質問の知らせ・中身は、管理者だけ（faq_chat_log.php は is_admin() のまま）
 */
function has_admin_authority(array $user): bool
{
    return is_admin($user) || is_admin_deputy_lead($user);
}

/** システムの役割の名前（G-16 に本人だけに出す）。役割のない人は空の文字列 */
function system_role_label(array $user): string
{
    if (is_admin($user)) {
        return 'システム管理者';
    }
    if (is_admin_deputy_lead($user)) {
        return 'システム管理者補佐（開発担当）';
    }
    return is_admin_deputy($user) ? 'システム管理者補佐' : '';
}

/** システム全体の管理（課・ユーザー・組織の改訂・項目・案件・注意の言葉）ができるか: 管理者と補佐 */
function can_manage_system(array $user): bool
{
    return is_admin($user) || is_admin_deputy($user);
}

/**
 * システム管理者・補佐のアカウントか。システムの管理のための権限で、運用の役割（所属の課・確認者・項目管理者）は持たない（K-096。DB でも止める）
 */
function is_system_account_id(int $userId): bool
{
    return db_val('SELECT 1 FROM users WHERE id = ? AND (is_admin = 1 OR is_admin_deputy = 1)', [$userId]) !== null;
}

/** 専門職（K-074）。ラインを管理せず、ラインや課に属する。下位の人のものを見られず、課長・確認者・項目管理者になれない */
const SPECIALIST_TITLE_LIST = ['技師', '担当課長', '担当部長'];

/** 本人のほかはだれも見ない専門職（課長も見ない。確認の対象・提出状況の人数・課の調査の対象に入れない） */
const SPECIALIST_HIDDEN_TITLE = '担当部長';

/**
 * 専門職の人（利用者 ID => 専門職の名前）。列のない DB（migrate.php の前）では空。
 *
 * @return array<int, string>
 */
function specialist_title_by_user_id(): array
{
    static $hasColumn = null;
    if ($hasColumn === null) {
        $hasColumn = in_array('specialist_title', array_column(db_all('PRAGMA table_info(users)'), 'name'), true);
    }
    $titleByUserId = [];
    foreach ($hasColumn ? db_all("SELECT id, specialist_title FROM users WHERE specialist_title <> ''") : [] as $specialistRow) {
        $titleByUserId[(int) $specialistRow['id']] = (string) $specialistRow['specialist_title'];
    }
    return $titleByUserId;
}

/** 専門職の名前（専門職でなければ空） */
function specialist_title_of(int $userId): string
{
    return specialist_title_by_user_id()[$userId] ?? '';
}

/** 表示する役職（専門職の人は、専門職の名前） */
function display_role_title(int $userId, string $roleTitle): string
{
    $specialistTitle = specialist_title_of($userId);
    return $specialistTitle !== '' ? $specialistTitle : $roleTitle;
}

/**
 * 課長・確認者の役割を、役職の名前で出す（「確認者」ではなく「課長代理」「主任」など）。
 * 課長は「課長」。確認者は役職（専門職なら専門職の名前）。役職が空・「一般」の確認者だけ「確認者」と出す。
 */
function reviewer_role_label(int $userId, string $roleTitle, bool $isFinal): string
{
    if ($isFinal) {
        return '課長';
    }
    $titleText = display_role_title($userId, $roleTitle);
    return ($titleText === '' || $titleText === '一般') ? '確認者' : $titleText;
}

/** 専門職の人のもの（報告・調査の回答・目標管理）を、その課の担当として見られるか。見られるのは課長だけ、担当部長はだれも見られない */
function specialist_viewable_as(string $specialistTitle, bool $isFinal): bool
{
    return $specialistTitle === '' || ($isFinal && $specialistTitle !== SPECIALIST_HIDDEN_TITLE);
}

/**
 * その課の担当（課長か、ほかの確認者か）として見られない専門職の人の ID
 *
 * @return int[]
 */
function specialist_unviewable_user_id_list(bool $isFinal): array
{
    return array_keys(array_filter(specialist_title_by_user_id(), function (string $specialistTitle) use ($isFinal): bool {
        return !specialist_viewable_as($specialistTitle, $isFinal);
    }));
}

/** SQL の NOT IN に入れる、見られない専門職の人の ID の並び（いなければ 0） */
function specialist_unviewable_id_sql(bool $isFinal): string
{
    return implode(',', specialist_unviewable_user_id_list($isFinal) ?: [0]);
}

/** 自分が確認者の課（課ID => is_final） */
function reviewer_departments(int $userId): array
{
    $out = [];
    foreach (db_all('SELECT department_id, is_final FROM department_reviewers WHERE user_id = ?', [$userId]) as $r) {
        $out[(int) $r['department_id']] = (int) $r['is_final'] === 1;
    }
    return $out;
}

function is_reviewer_of(int $userId, int $departmentId): bool
{
    return db_val('SELECT 1 FROM department_reviewers WHERE user_id = ? AND department_id = ?', [$userId, $departmentId]) !== null;
}

/** その課でチェックする確認者か（課長は常に。課長代理・主任は課長が決める。K-039） */
function reviewer_does_check(int $userId, int $departmentId): bool
{
    return db_val('SELECT 1 FROM department_reviewers WHERE user_id = ? AND department_id = ? AND (does_check = 1 OR is_final = 1)', [$userId, $departmentId]) !== null;
}

/**
 * 新しく確認者にしたときの「チェックする」の既定（K-039）: 課長と、役職が課長代理の人は「する」、ほか（主任など）は「しない」。
 */
function reviewer_default_does_check(int $userId, bool $isFinal): int
{
    if ($isFinal) {
        return 1;
    }
    return (string) db_val('SELECT role_title FROM users WHERE id = ?', [$userId]) === '課長代理' ? 1 : 0;
}

function is_final_reviewer_of(int $userId, int $departmentId): bool
{
    return db_val('SELECT 1 FROM department_reviewers WHERE user_id = ? AND department_id = ? AND is_final = 1', [$userId, $departmentId]) !== null;
}

/**
 * 課長（最終確認者）の役に合う役職（K-069）。役職は表示だけで権限には使わないが、合わない人を課長にするときは
 * 確かめを出し（G-14 の課の「課長」・一括の CSV）、ユーザーの一覧に「役職と役割が異なる」の印を出す。課長の代わり・お試しなどで任せることはある
 */
const FINAL_ROLE_TITLE_LIST = ['課長', '部長'];

function role_title_fits_final(string $roleTitle): bool
{
    return in_array($roleTitle, FINAL_ROLE_TITLE_LIST, true);
}

/**
 * 報告を見る範囲に使う役職の順位（K-085）。確認者は、自分より下の順位の人の報告だけを見る（横並び・上長の報告は見ない）。
 * 知らない役職は一般と同じ
 */
const REPORT_RANK_BY_ROLE_TITLE = ['一般' => 0, '主任' => 1, '課長代理' => 2, '課長' => 3, '部長' => 4];

function report_rank_of_title(string $roleTitle): int
{
    return REPORT_RANK_BY_ROLE_TITLE[$roleTitle] ?? 0;
}

/**
 * 確認者として報告を見るときの順位（K-085）。役職の順位と、役割の下限（課長は課長、課長でない確認者は主任）の高いほう。
 * 役職が役割に合わない人（課長の代わり・お試しなど。K-069）でも、役割の分は見られるようにする
 */
function reviewer_report_rank(string $roleTitle, bool $isFinal): int
{
    return max(report_rank_of_title($roleTitle), report_rank_of_title($isFinal ? '課長' : '主任'));
}

/** 利用者の役職（1 回の要求の中では覚えておく） */
function user_role_title(int $userId): string
{
    static $roleTitleByUserId = [];
    if (!isset($roleTitleByUserId[$userId])) {
        $roleTitleByUserId[$userId] = (string) db_val('SELECT role_title FROM users WHERE id = ?', [$userId]);
    }
    return $roleTitleByUserId[$userId];
}

/**
 * 報告の本人の順位（K-085）。役職の順位と、役割の下限（どこかの課の課長なら課長、確認者なら主任）の高いほう。
 * 役職が一般の課長（K-069）の報告を、主任が見ないようにする。1 回の要求の中では覚えておく
 */
function owner_report_rank(int $ownerUserId): int
{
    static $rankByUserId = [];
    if (!isset($rankByUserId[$ownerUserId])) {
        $roleRank = 0;
        foreach (reviewer_departments($ownerUserId) as $isFinal) {
            $roleRank = max($roleRank, report_rank_of_title($isFinal ? '課長' : '主任'));
        }
        $rankByUserId[$ownerUserId] = max(report_rank_of_title(user_role_title($ownerUserId)), $roleRank);
    }
    return $rankByUserId[$ownerUserId];
}

/**
 * 確認者（課長かどうか）として、その人の報告を役職の順位で見られるか（K-085）。
 * 専門職の人は順位で判定しない（専門職の決まり specialist_viewable_as() で、課長だけが見る。K-074）
 */
function reviewer_outranks_owner(int $viewerUserId, bool $isFinal, int $ownerUserId): bool
{
    if (specialist_title_of($ownerUserId) !== '') {
        return true;
    }
    return owner_report_rank($ownerUserId) < reviewer_report_rank(user_role_title($viewerUserId), $isFinal);
}

/** 課別項目を管理できるか（課の項目管理者、課長、管理者） */
function can_manage_fields_of(array $user, int $departmentId): bool
{
    if (can_manage_system($user)) {
        return true;
    }
    $uid = (int) $user['id'];
    if (is_final_reviewer_of($uid, $departmentId)) {
        return true;
    }
    return db_val('SELECT 1 FROM department_admins WHERE user_id = ? AND department_id = ?', [$uid, $departmentId]) !== null;
}

/**
 * 課と、その課が引き継いだ改訂前の課の ID（検索などで、改訂前の報告も含めるため）。
 *
 * @return int[]
 */
function department_with_predecessor_ids(int $departmentId): array
{
    $departmentIdSet = [$departmentId => true];
    $pendingDepartmentIdList = [$departmentId];
    while ($pendingDepartmentIdList) {
        $successorDepartmentId = array_pop($pendingDepartmentIdList);
        foreach (db_all('SELECT predecessor_department_id FROM department_successions WHERE successor_department_id = ?', [$successorDepartmentId]) as $successionRow) {
            $predecessorDepartmentId = (int) $successionRow['predecessor_department_id'];
            if (!isset($departmentIdSet[$predecessorDepartmentId])) {
                $departmentIdSet[$predecessorDepartmentId] = true;
                $pendingDepartmentIdList[] = $predecessorDepartmentId;
            }
        }
    }
    return array_keys($departmentIdSet);
}

/**
 * 確認者としての見る権限の一覧（確認者の設定 1 行ごと）。1 回の要求の中では覚えておく。
 *
 * @return array<int, array{departmentId: int, isFinal: bool, teamId: ?int, isTeamScoped: bool, reviewScope: string, coveredDepartmentIdSet: array<int, true>}>
 *   coveredDepartmentIdSet: その課と、組織の改訂で引き継いだ前の課（G-14 §6.6）
 *   isTeamScoped: 担当のラインの人の報告だけを見るか。「ラインごと」の課で課長でないとき（K-025）。担当のラインが無ければだれの報告も見ない（K-090。reviewer_grant_matches_team()）。
 *                 課全体の課では、主任もラインで絞らない（隣のラインの一般職も見る。隣のラインの主任は順位で見ない。K-098）
 *   reviewScope: 課の管理の仕方（department = 課全体・team = ラインごと）
 */
function report_view_grants(int $userId): array
{
    static $grantListByUserId = [];
    if (isset($grantListByUserId[$userId])) {
        return $grantListByUserId[$userId];
    }
    $grantList = [];
    // 専門職はラインを管理しないので、設定が残っていても、ほかの人の報告を見られない（K-074）
    foreach (specialist_title_of($userId) !== '' ? [] : db_all(
        'SELECT r.department_id, r.is_final, r.team_id, d.review_scope
           FROM department_reviewers r JOIN departments d ON d.id = r.department_id
          WHERE r.user_id = ?',
        [$userId]
    ) as $reviewerRow) {
        $isFinal = (int) $reviewerRow['is_final'] === 1;
        $teamId = $reviewerRow['team_id'] === null ? null : (int) $reviewerRow['team_id'];
        $grantList[] = [
            'departmentId'           => (int) $reviewerRow['department_id'],
            'isFinal'                => $isFinal,
            'teamId'                 => $teamId,
            // 「ラインごと」の課では、課長でない確認者はラインで絞る（隣のラインは見ない）。課全体の課では絞らない（主任も課の一般職を見る。K-098）
            'isTeamScoped'           => !$isFinal && $reviewerRow['review_scope'] === 'team',
            'reviewScope'            => (string) $reviewerRow['review_scope'],
            'coveredDepartmentIdSet' => array_fill_keys(department_with_predecessor_ids((int) $reviewerRow['department_id']), true),
        ];
    }
    $grantListByUserId[$userId] = $grantList;
    return $grantList;
}

/**
 * 利用者の今の課とライン（報告は人について回る。K-032・K-033）。1 回の要求の中では覚えておく。
 *
 * @return array{departmentId: ?int, teamId: ?int}
 */
function user_current_placement(int $userId): array
{
    static $placementByUserId = [];
    if (!isset($placementByUserId[$userId])) {
        $userRow = db_one('SELECT department_id, team_id FROM users WHERE id = ?', [$userId]);
        $placementByUserId[$userId] = [
            'departmentId' => $userRow === null || $userRow['department_id'] === null ? null : (int) $userRow['department_id'],
            'teamId'       => $userRow === null || $userRow['team_id'] === null ? null : (int) $userRow['team_id'],
        ];
    }
    return $placementByUserId[$userId];
}

/**
 * 確認者として、この報告を見られるか。
 * 報告の課（作成時の課）か、本人の今の課（K-032）を、その課かそれを引き継いだ課の確認者として見られるとき。
 * 「ラインごと」の課で担当のラインがある確認者は、本人の今のラインがそのラインのときだけ（K-033）。課長はラインに関係なく見る。
 * 本人の今の役職が、見る人より下の順位のときだけ（横並び・上長の報告は見ない。K-085）。ただし課全体の課では、課長代理どうしは見る（K-090。reviewer_grant_allows_rank()）。
 * 課全体の課の主任は、隣のラインの一般職も見る（隣のラインの主任は、同じ順位なので見ない。K-098）。
 *
 * @param bool $isFinalRequired true なら課長として（「限定」を見られるか）
 * @param bool $isOwnerDepartmentIncluded false なら、報告の課（作成時の課）からだけ判定する（チェックの人数を数えるとき）
 */
function reviewer_can_see_report(int $viewerUserId, array $report, bool $isFinalRequired, bool $isOwnerDepartmentIncluded = true): bool
{
    $ownerPlacement = user_current_placement((int) $report['user_id']);
    $ownerSpecialistTitle = specialist_title_of((int) $report['user_id']);
    $relevantDepartmentIdSet = [];
    if ($report['department_id'] !== null) {
        $relevantDepartmentIdSet[(int) $report['department_id']] = true;
    }
    if ($isOwnerDepartmentIncluded && $ownerPlacement['departmentId'] !== null) {
        $relevantDepartmentIdSet[$ownerPlacement['departmentId']] = true;
    }
    foreach (report_view_grants($viewerUserId) as $grant) {
        if ($isFinalRequired && !$grant['isFinal']) {
            continue;
        }
        // 専門職の報告は課長だけ。担当部長の報告は本人だけ（K-074）
        if (!specialist_viewable_as($ownerSpecialistTitle, $grant['isFinal'])) {
            continue;
        }
        if (!array_intersect_key($grant['coveredDepartmentIdSet'], $relevantDepartmentIdSet)) {
            continue;
        }
        if (!reviewer_grant_matches_team($grant, $ownerPlacement['teamId'])) {
            continue;
        }
        // 横並び・上長の報告は見ない（K-085）。兼務の課でも、その課の自分より下の人の報告は見る
        if (!reviewer_grant_allows_rank($viewerUserId, $grant, (int) $report['user_id'])) {
            continue;
        }
        return true;
    }
    return false;
}

/**
 * 確認者の設定 1 行で、その人（今のライン）の報告をラインから見られるか。ラインで絞る確認者（isTeamScoped）は、
 * 担当のラインと同じラインの人だけ。担当のラインが無ければ、だれも見ない（K-090。ラインに入っていない人も見ない）
 */
function reviewer_grant_matches_team(array $grant, ?int $ownerTeamId): bool
{
    if (!$grant['isTeamScoped']) {
        return true;
    }
    return $grant['teamId'] !== null && $ownerTeamId === $grant['teamId'];
}

/**
 * 確認者の設定 1 行（report_view_grants() の 1 つ）で、その人の報告を役職の順位から見られるか。
 * ふつうは自分より下の順位の人だけ（K-085）。課全体の課では、課長代理どうし（同じ課長代理の順位）も見て、チェックし合う（K-090）
 */
function reviewer_grant_allows_rank(int $viewerUserId, array $grant, int $ownerUserId): bool
{
    if (reviewer_outranks_owner($viewerUserId, $grant['isFinal'], $ownerUserId)) {
        return true;
    }
    $deputyRank = report_rank_of_title('課長代理');
    return $grant['reviewScope'] === 'department' && !$grant['isFinal'] && specialist_title_of($ownerUserId) === ''
        && reviewer_report_rank(user_role_title($viewerUserId), false) === $deputyRank && owner_report_rank($ownerUserId) === $deputyRank;
}

/**
 * 提出状況などで、その課の人の行を確認者に出すか（報告を開ける範囲と同じ決まり。人の今の課・ラインで判定する）。
 * 担当のラインだけを見る確認者には、ほかのラインの人を出さない（K-025・K-090）。順位の決まりは reviewer_grant_allows_rank()
 */
function reviewer_can_list_member(int $viewerUserId, int $departmentId, int $memberUserId): bool
{
    $memberPlacement = user_current_placement($memberUserId);
    foreach (report_view_grants($viewerUserId) as $grant) {
        if (!isset($grant['coveredDepartmentIdSet'][$departmentId])) {
            continue;
        }
        if (!reviewer_grant_matches_team($grant, $memberPlacement['teamId'])) {
            continue;
        }
        if (reviewer_grant_allows_rank($viewerUserId, $grant, $memberUserId)) {
            return true;
        }
    }
    return false;
}

/**
 * 報告を見られるか（共通編 §10.2）。本人と、確認者として見られる人（reviewer_can_see_report()）だけ。
 * 管理者でも、確認者でない課の報告は見られない（管理の権限と報告を見る権限は分ける）。
 * 下書きは本人だけ。削除済みは見られない。
 */
function can_view_report(array $user, array $report): bool
{
    if ($report['deleted_at'] !== null) {
        return false;
    }
    $uid = (int) $user['id'];
    if ((int) $report['user_id'] === $uid) {
        return true;
    }
    if ($report['status'] === 'draft') {
        return false;
    }
    return reviewer_can_see_report($uid, $report, false);
}

/** 「限定」の項目を見られるか（本人と、課長として報告を見られる人だけ。管理者でも課長でなければ見られない） */
function can_view_restricted(array $user, array $report): bool
{
    $uid = (int) $user['id'];
    if ((int) $report['user_id'] === $uid) {
        return true;
    }
    return reviewer_can_see_report($uid, $report, true);
}

/**
 * チェックを求める確認者（「チェック n/m」の m）。報告の課（作成時の課。引き継ぎを含む）の、有効な確認者のうち、
 * その報告を見られる人（ラインごとの課では担当のラインの人と、課全体の確認者・課長）。本人は除く。
 *
 * @return int[] 利用者 ID
 */
function report_expected_reviewer_ids(array $report): array
{
    $expectedReviewerIdList = [];
    // 「チェックしない」の課長代理・主任は数えない（K-039。課長は常にチェックする）
    foreach (db_all('SELECT DISTINCT r.user_id FROM department_reviewers r JOIN users u ON u.id = r.user_id AND u.is_active = 1
                      WHERE r.user_id <> ? AND (r.does_check = 1 OR r.is_final = 1)', [(int) $report['user_id']]) as $reviewerRow) {
        if (reviewer_can_see_report((int) $reviewerRow['user_id'], $report, false, false)) {
            $expectedReviewerIdList[] = (int) $reviewerRow['user_id'];
        }
    }
    return $expectedReviewerIdList;
}

/**
 * 報告のチェックの数（「チェック n/m」）。n は今の revision でチェック済みの、チェックを求める確認者の数。
 *
 * @return array{checked: int, expected: int}
 */
function report_check_counts(array $report): array
{
    $expectedReviewerIdList = report_expected_reviewer_ids($report);
    $checkedCount = 0;
    if ($expectedReviewerIdList) {
        $checkedUserIdSet = array_fill_keys(array_map('intval', array_column(
            db_all('SELECT user_id FROM report_reviews WHERE report_id = ? AND checked_revision >= ?', [(int) $report['id'], (int) $report['revision']]),
            'user_id'
        )), true);
        foreach ($expectedReviewerIdList as $expectedReviewerId) {
            $checkedCount += isset($checkedUserIdSet[$expectedReviewerId]) ? 1 : 0;
        }
    }
    return ['checked' => $checkedCount, 'expected' => count($expectedReviewerIdList)];
}

/**
 * 報告の中身を見られる課（課ID => 課の行）。確認者（課長を含む）の課だけ。管理者でも確認者でなければ含まない。
 * 横並び（G-09）・検索（G-20）などの中身を出す画面で使う。
 */
function reviewable_departments(array $user): array
{
    $out = [];
    foreach (db_all(
        'SELECT d.* FROM departments d JOIN department_reviewers r ON r.department_id = d.id
          WHERE r.user_id = ? AND d.is_active = 1 ORDER BY d.sort_order, d.id',
        [(int) $user['id']]
    ) as $d) {
        $out[(int) $d['id']] = $d;
    }
    return $out;
}

/** 課長として扱う課（課ID => 課の行）。最終確認者の課だけ（管理者でも課長でなければ含まない） */
function final_departments(array $user): array
{
    $out = [];
    foreach (reviewable_departments($user) as $id => $d) {
        if (is_final_reviewer_of((int) $user['id'], $id)) {
            $out[$id] = $d;
        }
    }
    return $out;
}

/**
 * 提出状況（G-08）を見られる課（課ID => 課の行）。確認者の課と、管理者は全課。
 * 提出状況は中身を出さない（提出したか・チェックの数だけ）ので、管理者は運用のために全課を見られる。
 */
function status_departments(array $user): array
{
    if (!can_manage_system($user)) {
        return reviewable_departments($user);
    }
    $departmentById = [];
    foreach (db_all('SELECT * FROM departments WHERE is_active = 1 ORDER BY sort_order, id') as $departmentRow) {
        $departmentById[(int) $departmentRow['id']] = $departmentRow;
    }
    return $departmentById;
}

/**
 * メニューのまとまり（K-096。上から順に出す）。
 * 「課の設定」「システムの管理」は管理の画面（G-21。管理のトップのカードと、管理画面どうしの切り替え）
 */
const MENU_GROUPS = ['ホーム', '報告・目標', '精算', '確認', '課の設定', 'システムの管理', 'ヘルプ・アカウント'];

/**
 * ホームのカードの説明に使う、画面ごとの短い言葉（K-096）。説明は、その人に出るボタンの言葉をつないで作る（人によって食い違わないように）。
 * システムの管理は、小分けごとの言葉（MENU_SUBGROUP_PHRASES）でつなぐ。管理のトップは説明に入れない
 */
const MENU_ITEM_PHRASES = [
    '/reports/mine.php' => '月次報告', '/reports/comments.php' => 'コメント', '/reports/search.php' => '検索',
    '/goals/index.php' => '目標管理シート', '/reflection/index.php' => '業務の振り返り',
    '/expenses/index.php' => '通勤定期代の精算書（承認は要りません）',
    '/status/index.php' => '課の報告の提出状況', '/export/index.php' => '報告の出力', '/surveys/manage.php' => '臨時の調査', '/surveys/results.php' => '調査の結果',
    '/admin/department.php' => '課の締め日・確認者', '/admin/fields.php' => '報告の項目', '/admin/comment_templates.php' => 'コメントの定型文', '/admin/messages.php' => '画面の文言',
    '/faq.php' => 'よくある質問', '/requests/index.php' => '要望・依頼', '/account.php' => 'パスワードと 2 段階認証の設定',
];
const MENU_SUBGROUP_PHRASES = ['受け付け・知らせ' => '要望・お知らせ', '組織とアカウント' => '組織とアカウント', '保守' => 'システムの保守'];
/** 管理の画面のまとまり（G-21） */
const ADMIN_MENU_GROUPS = ['課の設定', 'システムの管理'];

/**
 * メニュー（K-096）。要素は [パス, 名前, まとまり, まとまりの中の小分け（無ければ ''）]。並びは MENU_GROUPS の順。
 * 権限で出すものを決める。管理の画面が 2 つ以上あれば、管理のトップ（G-21）を管理のまとまりの先頭に置く
 *
 * @return array<int, array{0: string, 1: string, 2: string, 3: string}>
 */
function menu_items(array $user): array
{
    $userId = (int) $user['id'];
    $isAdmin = can_manage_system($user);   // 管理者と補佐（補佐は画面の中で個々の情報を出さない）
    $isFinalByReviewerDepartmentId = reviewer_departments($userId);   // 課 ID => 課長か
    $isReviewer = (bool) $isFinalByReviewerDepartmentId;
    $isFinalReviewer = in_array(true, $isFinalByReviewerDepartmentId, true);
    // 報告の画面（自分の報告・コメント・検索）は、所属の課があるか、確認者か、前に出した報告がある人だけ（K-096）
    // 管理者・補佐はシステムの管理のためのアカウントで、運用の役割は別のアカウントで持つ。報告・目標・精算・確認を出さない（K-096）
    $isSystemOnlyAccount = $isAdmin;
    $hasReportScreens = !$isSystemOnlyAccount && ($user['department_id'] !== null || $isReviewer
        || db_val('SELECT 1 FROM report_records WHERE user_id = ? LIMIT 1', [$userId]) !== null);
    $items = [['/index.php', 'ホーム', 'ホーム', '']];
    if ($hasReportScreens) {
        $items[] = ['/reports/mine.php', '自分の報告', '報告・目標', ''];
        $items[] = ['/reports/comments.php', 'コメント', '報告・目標', ''];
        $items[] = ['/reports/search.php', '検索', '報告・目標', ''];
    }
    if (!$isSystemOnlyAccount) {
        $items = array_merge($items, [
            ['/goals/index.php', '目標管理シート', '報告・目標', ''],      // G-27（全員。本人・課長・課長代理だけが見る。K-064）
            ['/reflection/index.php', '業務の振り返り', '報告・目標', ''],  // G-29（全員。本人・課長・課長代理だけが見る）
            ['/expenses/index.php', '通勤定期代の精算', '精算', ''],       // G-26（全員。月次報告とは別。自分の精算書だけ。承認は要らない。K-063）
        ]);
    }
    if ($isReviewer && !$isSystemOnlyAccount) {
        $items[] = ['/status/index.php', '提出状況', '確認', ''];
    }
    if ($isFinalReviewer && !$isSystemOnlyAccount) {
        $items[] = ['/export/index.php', '出力', '確認', ''];
    }
    if ($isFinalReviewer || survey_can_manage_all_departments($user)) {
        $items[] = ['/surveys/manage.php', '臨時の調査', '確認', ''];   // 管理者・補佐・人財管理者は全課共通の調査（K-066）
    }
    if (survey_has_result_viewing_menu($user)) {
        $items[] = ['/surveys/results.php', '調査の結果', '確認', ''];   // 部長以上・依頼元の担当が、全課共通の調査の集計を見る（K-067）
    }
    if ($isFinalReviewer) {
        $items[] = ['/admin/department.php', '課の管理', '課の設定', ''];   // 課長が自分の課を管理する（G-23。K-042）
    } elseif (has_admin_authority($user)) {
        $items[] = ['/admin/department.php', '課の管理', 'システムの管理', '組織とアカウント'];   // 管理者・補佐（開発担当）はどの課も（K-097）
    }
    if ($isAdmin || $isFinalReviewer || db_val('SELECT 1 FROM department_admins WHERE user_id = ?', [$userId]) !== null) {
        $items[] = ['/admin/fields.php', '項目マスタ', '課の設定', ''];
    }
    if ($isReviewer || comment_template_manageable_departments($user)) {
        $items[] = ['/admin/comment_templates.php', 'コメントの定型文', '課の設定', ''];
    }
    if ($isAdmin) {
        $items[] = ['/requests/index.php', '要望・依頼', 'システムの管理', '受け付け・知らせ'];   // 管理者・補佐: 受けて対応する（G-22）
        $items[] = ['/admin/notices.php', '更新のお知らせ', 'システムの管理', '受け付け・知らせ'];   // 便利機能 A
        $items[] = ['/admin/faq_logs.php', 'よくある質問の記録', 'システムの管理', '受け付け・知らせ'];   // G-25 §2.7
    }
    if (msg_can_edit($user)) {
        // 画面に出す文言（全体で 1 つ）。システムの管理の権限のない人（システムの管理担当の課長）は「課の設定」に出す（K-096）
        $items[] = $isAdmin ? ['/admin/messages.php', 'メッセージ', 'システムの管理', '受け付け・知らせ'] : ['/admin/messages.php', 'メッセージ', '課の設定', ''];
    }
    if ($isAdmin) {
        $items[] = ['/admin/org.php', '組織・ユーザー', 'システムの管理', '組織とアカウント'];
        $items[] = ['/admin/projects.php', '案件の管理', 'システムの管理', '組織とアカウント'];
        $items[] = ['/admin/sessions.php', 'アクセス中の利用者', 'システムの管理', '組織とアカウント'];   // G-28 §11（システム管理者と補佐の全員。K-093）
        if (has_admin_authority($user)) {
            $items[] = ['/admin/security.php', 'アカウントの凍結', 'システムの管理', '組織とアカウント'];   // G-14 §6.11（管理者・補佐（開発担当）。K-075）
            $items[] = ['/admin/system.php', 'システムの状態', 'システムの管理', '保守'];      // G-28（管理者・補佐（開発担当）。K-079 の第 1 段）
            $items[] = ['/admin/errors.php', 'エラーの記録', 'システムの管理', '保守'];        // G-28
        }
        $items[] = ['/admin/logs.php', '記録・削除データ', 'システムの管理', '保守'];
        // DB の保守（G-28 §10。K-084・K-091）: 役割ごとに画面が違う。一人に見えるのは 1 つなので、名前はどれも「DB の保守」
        if (is_admin($user)) {
            $items[] = ['/admin/db_maint.php', 'DB の保守', 'システムの管理', '保守'];   // システム管理者。補佐（開発担当）の承認も出す
        } elseif (has_admin_authority($user)) {
            $items[] = ['/admin/db_maint_lead.php', 'DB の保守', 'システムの管理', '保守'];   // 補佐（開発担当）。承認があるときだけ作業
        } elseif (is_admin_deputy($user)) {
            $items[] = ['/admin/db_maint_deputy.php', 'DB の保守', 'システムの管理', '保守'];   // ふつうの補佐。補佐（開発担当）の鍵と保守の承認を出す
        }
    }
    $items[] = ['/faq.php', 'よくある質問', 'ヘルプ・アカウント', ''];   // 便利機能 J（全員）
    if (!$isAdmin && $isReviewer) {
        $items[] = ['/requests/index.php', '要望・依頼', 'ヘルプ・アカウント', ''];   // 課長・確認者: システム管理者へ出す（G-22）
    }
    $items[] = ['/account.php', 'アカウント設定', 'ヘルプ・アカウント', ''];
    // 管理の画面が 2 つ以上あれば、管理のトップ（G-21）を管理のまとまりの先頭に置く（1 つだけの人は、その画面を直に開く。K-096）
    $adminItemCount = count(array_filter($items, function (array $menuItem): bool { return in_array($menuItem[2], ADMIN_MENU_GROUPS, true); }));
    foreach ($adminItemCount >= 2 ? $items : [] as $itemIndex => $menuItem) {
        if (in_array($menuItem[2], ADMIN_MENU_GROUPS, true)) {
            array_splice($items, $itemIndex, 0, [['/admin/index.php', '管理のトップ', $menuItem[2], '']]);
            break;
        }
    }
    // MENU_GROUPS の順に並べる（同じまとまりの中は、上で足した順）
    $groupOrder = array_flip(MENU_GROUPS);
    $positionByIndex = array_keys($items);
    usort($positionByIndex, function (int $leftIndex, int $rightIndex) use ($items, $groupOrder): int {
        return [$groupOrder[$items[$leftIndex][2]], $leftIndex] <=> [$groupOrder[$items[$rightIndex][2]], $rightIndex];
    });
    return array_map(function (int $itemIndex) use ($items): array { return $items[$itemIndex]; }, $positionByIndex);
}

/** 管理の画面（課の設定・システムの管理）のメニュー（G-21） */
function admin_menu_items(array $user): array
{
    return array_values(array_filter(menu_items($user), function (array $menuItem): bool {
        return in_array($menuItem[2], ADMIN_MENU_GROUPS, true);
    }));
}

/**
 * ホームのカード（K-096）: まとまりごとに、説明と、小分けごとの入口。ホームのまとまりは出さない
 *
 * @return array<int, array{label: string, description: string, sectionList: array<int, array{label: string, itemList: array}>}>
 */
function menu_cards(array $user): array
{
    $cardByGroup = [];
    foreach (menu_items($user) as $menuItem) {
        [$path, $label, $groupName, $subgroupName] = $menuItem;
        if ($groupName === 'ホーム') {
            continue;
        }
        $cardByGroup[$groupName] = $cardByGroup[$groupName] ?? ['label' => $groupName, 'description' => '', 'sectionList' => []];
        $sectionList = &$cardByGroup[$groupName]['sectionList'];
        if (!$sectionList || end($sectionList)['label'] !== $subgroupName) {
            $sectionList[] = ['label' => $subgroupName, 'itemList' => []];
        }
        $sectionList[count($sectionList) - 1]['itemList'][] = ['path' => $path, 'label' => $label];
        unset($sectionList);
    }
    // 説明は、その人に出るボタンの言葉から作る（システムの管理は小分けの言葉。同じ言葉は 1 回だけ）
    foreach ($cardByGroup as $groupName => $menuCard) {
        $phraseList = [];
        foreach ($menuCard['sectionList'] as $menuSection) {
            if ($menuSection['label'] !== '' && isset(MENU_SUBGROUP_PHRASES[$menuSection['label']])) {
                $phraseList[] = MENU_SUBGROUP_PHRASES[$menuSection['label']];
                continue;
            }
            foreach ($menuSection['itemList'] as $menuLink) {
                if (isset(MENU_ITEM_PHRASES[$menuLink['path']])) {
                    $phraseList[] = MENU_ITEM_PHRASES[$menuLink['path']];
                }
            }
        }
        $cardByGroup[$groupName]['description'] = implode($groupName === 'システムの管理' ? '、' : '・', array_values(array_unique($phraseList)));
    }
    return array_values($cardByGroup);
}

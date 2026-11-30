<?php
// 全課共通の調査の集計（G-11 の結果と G-10 の印刷で共通。K-066）。include で使う部品（render() では使わない）
/** @var array $overallTallyList survey_tally() の結果（全課） */
/** @var array $departmentBreakdownList survey_department_breakdown() の結果 */
/** @var string $headingTag 質問の見出しのタグ（h2 か h3） */
/** @var array $overallTextAnswerList survey_text_answers() の結果（自由記入。全課の分だけ） */
$headingTag = $headingTag ?? 'h3';
$overallTextAnswerList = $overallTextAnswerList ?? [];
?>
<<?= $headingTag ?>>課ごとの回答の状況</<?= $headingTag ?>>
<table class="table print-table survey-tally-table">
  <thead><tr><th>課</th><th class="num">対象</th><th class="num">回答</th><th class="num">回答率</th><th class="survey-bar-cell">グラフ</th></tr></thead>
  <tbody>
  <?php foreach ($departmentBreakdownList as $departmentBreakdown):
      $departmentRatePercent = $departmentBreakdown['target_count'] > 0 ? (int) round($departmentBreakdown['respondent_count'] * 100 / $departmentBreakdown['target_count']) : null; ?>
    <tr><td><?= h($departmentBreakdown['department_name']) ?></td><td class="num"><?= (int) $departmentBreakdown['target_count'] ?></td>
      <td class="num"><?= (int) $departmentBreakdown['respondent_count'] ?></td><td class="num"><?= $departmentRatePercent === null ? '—' : $departmentRatePercent . '%' ?></td>
      <td class="survey-bar-cell"><?= survey_bar_svg($departmentRatePercent) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="note"><?= h_phrases('課は今の所属で数えます。課ごとの内訳の割合は、その課の回答者数に対する % です。') ?></p>

<?php foreach ($overallTallyList as $questionNumber => $tally): $questionId = (int) $tally['question']['id']; ?>
<div class="survey-tally">
  <<?= $headingTag ?>><?= ($questionNumber + 1) ?>. <?= h($tally['question']['label']) ?><?php if ($tally['is_multiple']): ?><span class="note">（複数回答）</span><?php endif; ?></<?= $headingTag ?>>
  <table class="table print-table survey-tally-table">
    <thead><tr><th>選択肢（全課）</th><th class="num">件数</th><th class="num">割合</th><th class="survey-bar-cell">グラフ</th></tr></thead>
    <tbody>
    <?php foreach ($tally['option_tally_list'] as $optionTally): ?>
      <tr><td><?= h($optionTally['label']) ?></td><td class="num"><?= (int) $optionTally['count'] ?></td>
        <td class="num"><?= $optionTally['percent'] === null ? '—' : (int) $optionTally['percent'] . '%' ?></td>
        <td class="survey-bar-cell"><?= survey_bar_svg($optionTally['percent']) ?></td></tr>
    <?php endforeach; ?>
      <?php if ($tally['unanswered_count'] !== null): ?><tr class="muted"><td>未回答</td><td class="num"><?= (int) $tally['unanswered_count'] ?></td><td></td><td></td></tr><?php endif; ?>
      <?php if (($tally['not_applicable_count'] ?? null) !== null): ?><tr class="muted"><td>対象外（条件に合わず出なかった）</td><td class="num"><?= (int) $tally['not_applicable_count'] ?></td><td></td><td></td></tr><?php endif; ?>
    </tbody>
  </table>
  <div class="table-input">
  <table class="table print-table survey-cross-table">
    <thead><tr><th>課ごと</th><?php foreach ($tally['option_tally_list'] as $optionTally): ?><th class="num"><?= h($optionTally['label']) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($departmentBreakdownList as $departmentBreakdown): $departmentTally = $departmentBreakdown['tally_by_question_id'][$questionId] ?? null; ?>
      <tr><td><?= h($departmentBreakdown['department_name']) ?><span class="note">（回答 <?= (int) $departmentBreakdown['respondent_count'] ?> 人）</span></td>
      <?php if ($departmentTally === null): ?>
        <td colspan="<?= count($tally['option_tally_list']) ?>" class="note">回答なし</td>
      <?php else: foreach ($departmentTally['option_tally_list'] as $departmentOptionTally): ?>
        <td class="num"><?= (int) $departmentOptionTally['count'] ?><span class="note">（<?= $departmentOptionTally['percent'] === null ? '—' : (int) $departmentOptionTally['percent'] . '%' ?>）</span></td>
      <?php endforeach; endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endforeach; ?>
<?php foreach ($overallTextAnswerList as $textAnswer): ?>
<div class="survey-tally survey-text-answers">
  <<?= $headingTag ?>><?= h($textAnswer['question']['label']) ?><span class="note">（自由記入。<?= count($textAnswer['text_list']) ?> 件・未回答 <?= (int) $textAnswer['unanswered_count'] ?> 人<?= $textAnswer['not_applicable_count'] !== null ? '・対象外 ' . (int) $textAnswer['not_applicable_count'] . ' 人' : '' ?>）</span></<?= $headingTag ?>>
  <p class="note"><?= h_phrases('全課の答えを、名前を付けずに文の順に並べています（課ごとには出しません）。') ?></p>
  <?php if (!$textAnswer['text_list']): ?><p class="note">答えはありません。</p><?php endif; ?>
  <ul class="list survey-text-list">
    <?php foreach ($textAnswer['text_list'] as $answerText): ?><li><?= h_lines($answerText) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php endforeach; ?>

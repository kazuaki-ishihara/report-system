<?php
$flashes = take_flashes();
?><!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($title) ?> <?= h(t('G00', 'title_suffix')) ?></title>
<link rel="stylesheet" href="<?= h(asset_url('/css/app.css')) ?>">
<?= json_script_html('ui-text', t_prefixed('G00', 'js.')) ?>
<script src="<?= h(asset_url('/js/app.js')) ?>" defer></script>
</head>
<body>
<header class="app-header">
  <a class="app-title" href="<?= h(url('/index.php')) ?>"><?= h(t('G00', 'app_name')) ?></a>
  <?php if ($user !== null && ($_SESSION['stage'] ?? '') === 'full'): ?>
  <details class="app-menu">
    <summary><?= h(t('G00', 'menu')) ?></summary>
    <nav>
      <?php
      $previousMenuGroupName = ''; $previousMenuSubgroupName = ''; foreach (menu_items($user) as $menuItem): ?>
        <?php if ($menuItem[2] !== $previousMenuGroupName): $previousMenuGroupName = $menuItem[2]; $previousMenuSubgroupName = ''; ?><span class="menu-group"><?= h($menuItem[2]) ?></span><?php endif; ?>
        <?php if ($menuItem[3] !== '' && $menuItem[3] !== $previousMenuSubgroupName): $previousMenuSubgroupName = $menuItem[3]; ?><span class="menu-subgroup"><?= h($menuItem[3]) ?></span><?php endif; ?>
        <a href="<?= h(url($menuItem[0])) ?>"><?= h($menuItem[1]) ?></a>
      <?php endforeach; ?>
      <form method="post" action="<?= h(url('/logout.php')) ?>">
        <?= form_hidden(false) ?>
        <button type="submit" class="link-button"><?= h(t('G00', 'logout')) ?></button>
      </form>
    </nav>
  </details>
  <?php endif; ?>
</header>
<main class="app-main<?= ($adminSectionPath ?? null) !== null ? ' admin-main' : '' ?>">
  <?php if (($adminSectionPath ?? null) !== null && $user !== null):
      $adminMenuItemList = admin_menu_items($user);
      $adminSectionLabel = '';
      foreach ($adminMenuItemList as $adminMenuItem) {
          if ($adminMenuItem[0] === $adminSectionPath) {
              $adminSectionLabel = $adminMenuItem[1];
          }
      } ?>
    <nav class="admin-nav" aria-label="<?= h(t('G00', 'admin_screen')) ?>">
      <p class="breadcrumb">
        <a href="<?= h(url('/admin/index.php')) ?>"><?= h(t('G00', 'admin_short')) ?></a>
        <?php if ($adminSectionPath !== '/admin/index.php' && $adminSectionLabel !== ''): ?> › <a href="<?= h(url($adminSectionPath)) ?>"><?= h($adminSectionLabel) ?></a><?php endif; ?>
        <?php if ($title !== $adminSectionLabel && $adminSectionPath !== '/admin/index.php'): ?> › <span><?= h($title) ?></span><?php endif; ?>
      </p>
      <div class="admin-section-tabs">
        <?php $previousAdminTabGroupName = null; foreach ($adminMenuItemList as $adminMenuItem):
            $adminTabGroupName = $adminMenuItem[0] === '/admin/index.php' ? '' : ($adminMenuItem[3] !== '' ? $adminMenuItem[3] : $adminMenuItem[2]); ?>
          <?php if ($adminTabGroupName !== $previousAdminTabGroupName): ?>
            <?php if ($previousAdminTabGroupName !== null): ?></span><?php endif; $previousAdminTabGroupName = $adminTabGroupName; ?>
            <span class="admin-tab-group"><?php if ($adminTabGroupName !== ''): ?><span class="admin-tab-group-label"><?= h($adminTabGroupName) ?></span><?php endif; ?>
          <?php endif; ?>
          <a href="<?= h(url($adminMenuItem[0])) ?>" class="<?= $adminMenuItem[0] === $adminSectionPath ? 'active' : '' ?>"><?= h($adminMenuItem[1]) ?></a>
        <?php endforeach; ?>
        <?php if ($previousAdminTabGroupName !== null): ?></span><?php endif; ?>
      </div>
    </nav>
  <?php endif; ?>
  <?php if (($screenHelpText ?? '') !== ''): ?>
    <details class="screen-help no-print">
      <summary><?= h(t('G00', 'help_toggle')) ?></summary>
      <div class="screen-help-body"><?= h_phrases($screenHelpText) ?></div>
    </details>
  <?php endif; ?>
  <?php if (($user ?? null) !== null && maintenance_state() === null && maintenance_pending_state() !== null): ?>
    <div class="flash flash-error maintenance-pending-notice" role="alert"><?= h_phrases(maintenance_pending_notice_text()) ?></div>
  <?php endif; ?>
  <?php if (($user ?? null) !== null && maintenance_state() !== null): ?>
    <div class="flash flash-error maintenance-notice" role="alert"><?= h_phrases(can_manage_system($user) ? msg('warning.maintenance_active_admin') : maintenance_notice_text()) ?></div>
  <?php endif; ?>
  <?php foreach ($flashes as $f): ?>
    <div class="flash flash-<?= h($f['type']) ?>" role="status"><?= h_phrases($f['message']) ?></div>
  <?php endforeach; ?>
  <?= $content ?>
</main>
</body>
</html>

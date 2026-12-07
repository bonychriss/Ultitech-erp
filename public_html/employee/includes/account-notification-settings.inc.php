<?php
/**
 * Account ? Notification settings (module + email toggles).
 *
 * @var callable $esc
 */
$notifLib = dirname(__DIR__, 2) . '/notifications-ui/lib.php';
if (is_file($notifLib)) {
    require_once $notifLib;
}

$psNotifModules = function_exists('notificationsUiModuleOptions')
    ? notificationsUiModuleOptions()
    : [];
$psNotifPrefs = function_exists('notificationsUiGetPreferences')
    ? notificationsUiGetPreferences()
    : ['modules' => [], 'emailAlerts' => false];
$psNotifEnabled = is_array($psNotifPrefs['modules'] ?? null) ? $psNotifPrefs['modules'] : [];
$psNotifEmail = !empty($psNotifPrefs['emailAlerts']);
$psNotifApi = function_exists('app_url')
    ? app_url('/api/notifications.php')
    : '../api/notifications.php';
$psNotifCentreUrl = function_exists('company_url')
    ? company_url('notifications.php')
    : (function_exists('app_url') ? app_url('/notifications.php') : '../notifications.php');
$psNotifEnabledCount = 0;
foreach ($psNotifModules as $opt) {
    $id = (string) ($opt['id'] ?? '');
    if ($id !== '' && ($psNotifEnabled[$id] ?? true)) {
        $psNotifEnabledCount++;
    }
}
?>
<section
    class="editor-section ps-pref"
    id="ps-pref-notifications"
    hidden
    data-notif-api="<?= $esc($psNotifApi) ?>"
>
    <div class="ps-profile-card ps-profile-card--notifications">
        <div class="section-header ps-sec-head">
            <span class="ps-sec-icon"><i class="far fa-bell"></i></span>
            <div>
                <h2 class="section-title">Notifications</h2>
                <p class="section-subtitle">Choose which modules can alert you. Changes save automatically.</p>
            </div>
            <div class="ps-notif-status" id="psNotifStatus" aria-live="polite"></div>
        </div>

        <div class="ps-notif-toolbar">
            <p class="ps-notif-count" id="psNotifCount">
                <?= (int) $psNotifEnabledCount ?> of <?= count($psNotifModules) ?> modules enabled
            </p>
            <div class="ps-notif-bulk">
                <button type="button" class="ps-pref-btn ps-pref-btn--ghost" id="psNotifEnableAll">Enable all</button>
                <button type="button" class="ps-pref-btn ps-pref-btn--ghost" id="psNotifDisableAll">Disable all</button>
            </div>
        </div>

        <?php if ($psNotifModules === []): ?>
            <p class="ps-pref-empty">Notification preferences are not available right now.</p>
        <?php else: ?>
            <div class="ps-a11y-toggles ps-notif-modules" id="psNotifModules">
                <?php foreach ($psNotifModules as $opt):
                    $id = (string) ($opt['id'] ?? '');
                    if ($id === '') {
                        continue;
                    }
                    $label = (string) ($opt['label'] ?? $id);
                    $desc = (string) ($opt['description'] ?? '');
                    $color = (string) ($opt['color'] ?? '#64748b');
                    $on = ($psNotifEnabled[$id] ?? true) !== false;
                    ?>
                    <label class="ps-a11y-toggle">
                        <span class="ps-a11y-toggle-copy ps-notif-copy">
                            <span class="ps-notif-mod-row">
                                <span class="ps-notif-dot" style="background:<?= $esc($color) ?>" aria-hidden="true"></span>
                                <strong><?= $esc($label) ?></strong>
                            </span>
                            <?php if ($desc !== ''): ?>
                                <small><?= $esc($desc) ?></small>
                            <?php endif; ?>
                        </span>
                        <span class="ps-switch">
                            <input
                                type="checkbox"
                                data-notif-module="<?= $esc($id) ?>"
                                aria-label="<?= $esc($label) ?> notifications"
                                <?= $on ? 'checked' : '' ?>
                            >
                            <span class="ps-switch-track" aria-hidden="true"><span class="ps-switch-thumb"></span></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="ps-profile-card" style="margin-top:0.85rem;">
        <label class="ps-a11y-toggle" style="border:0;border-radius:0;padding:0.15rem 0;">
            <span class="ps-a11y-toggle-copy">
                <strong>Email alerts</strong>
                <small>Also send important alerts to your account email.</small>
            </span>
            <span class="ps-switch">
                <input
                    type="checkbox"
                    id="psNotifEmail"
                    aria-label="Email alerts"
                    <?= $psNotifEmail ? 'checked' : '' ?>
                >
                <span class="ps-switch-track" aria-hidden="true"><span class="ps-switch-thumb"></span></span>
            </span>
        </label>
    </div>

    <div class="ps-pref-actions" style="margin-top:1rem;">
        <a href="<?= $esc($psNotifCentreUrl) ?>" class="ps-pref-btn ps-pref-btn--ghost">
            <i class="far fa-bell" aria-hidden="true"></i> Open notifications
        </a>
        <span class="ps-pref-note" id="psNotifNote">Changes apply to your in-app alerts.</span>
    </div>
</section>

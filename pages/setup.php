<?php
include '../../../include/db.php';
include '../../../include/authenticate.php';
require_once dirname(__FILE__, 2) . '/include/report.php';
require_once dirname(__FILE__, 2) . '/include/people.php';

// Admins only
if (!checkperm('a')) {
    exit($lang['error-permissiondenied']);
}

$self        = $_SERVER['PHP_SELF'];
$plugins_url = $baseurl_short . 'pages/team/team_plugins.php';
$plugin_url  = get_plugin_path('rights_manager', true);
$h           = 'rights_manager_h';
$str         = function ($v) { return is_scalar($v) ? trim((string) $v) : ''; };
$ints        = function ($v) { return array_values(array_filter(array_map('intval', is_array($v) ? $v : explode(',', is_scalar($v) ? (string) $v : '')))); };
$action      = $str($_POST['action'] ?? '');
$errors      = array();
$reset_open  = false;

// ResourceSpace creates the tables of a plugin only when they are first used
foreach (array('consentmanager' => array('consent', 'resource_consent'), 'licensemanager' => array('license', 'resource_license'), 'faces' => array('resource_face')) as $p => $tables) {
    if (is_plugin_activated($p) && !rights_manager_tables_exist($tables)) {
        check_db_structs();
        break;
    }
}
rights_manager_install();
$src  = rights_manager_sources();
$tabs = array('overview' => 'Overview', 'collections' => 'Collections');
if ($src['faces']) {
    $tabs['people'] = 'People';
    $tabs['faces']  = 'Faces';
}
$tabs += array('resources' => 'Resources', 'records' => 'Consents and licences', 'rules' => 'Rules and history', 'protect' => 'Downloads and sharing', 'names' => 'File names', 'settings' => 'Settings');
$tab  = $str($_REQUEST['tab'] ?? '');
$tab  = isset($tabs[$tab]) ? $tab : 'overview';
$go   = function (array $params) use ($self) {
    redirect($self . '?' . http_build_query($params));
    exit;
};

// ---- Handle form actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '') {
    if (!enforcePostRequest(false)) {
        $errors[] = 'The request could not be verified. Reload the page and try again.';
    } elseif ($action === 'assign') {
        // license, consent (for everyone): to collections; person: consent to people, everywhere or in collections
        $what    = $str($_POST['kind'] ?? '');
        $scope   = $what === 'person' ? 'person' : 'folder';
        $kind    = $what === 'license' ? 'license' : 'consent';
        $tree    = rights_manager_tree();
        $folders = array_values(array_filter(array_unique($ints($_POST['folders'] ?? '')), function ($f) use ($tree) { return isset($tree[$f]); }));
        $people  = $scope === 'person' ? rights_manager_known_people(array_unique($ints($_POST['people'] ?? ''))) : array();
        $all     = $scope === 'person' && $str($_POST['where'] ?? '') === 'all';
        $targets = $scope === 'person' ? $people : $folders;
        $limit   = $scope === 'person' && !$all ? $folders : array(0);
        $record  = (int) $str($_POST['record'] ?? '');
        $n       = 0;
        $warn    = '';
        if (!$targets || !$limit) {
            $errors[] = $scope === 'person' && !$people ? 'Select at least one person.' : 'Select at least one collection.';
        } elseif (count($targets) * count($limit) > 2000) {
            $errors[] = 'These are more than 2000 assignments (people x collections). Select fewer people, or a collection further up.';
        } elseif ($record > 0) {
            $n = rights_manager_assign($kind, $scope, $targets, $record, $err, $limit);
            if ($err !== '') {
                $errors[] = $err;
            }
        } else {
            $data  = array('expires' => $str($_POST['expires'] ?? ''), 'usage' => (array) ($_POST['usage'][$what] ?? array()), 'description' => $str($_POST['description'] ?? ''));
            $names = $scope === 'person' ? rights_manager_names() : array();
            if ($data['description'] === '' && $limit !== array(0)) { // tells the consents of one person apart
                $data['description'] = mb_substr('Only in: ' . implode('; ', array_map('rights_manager_folder_name', $limit)), 0, 1000);
            }
            // People: one new consent per person, named after the person. Collections: one record.
            foreach ($scope === 'person' ? $targets : array(0) as $t) {
                $data['name'] = $scope === 'person' ? ($names[$t] ?? '#' . $t) : $str($_POST['name'] ?? '');
                $new          = rights_manager_create_record($kind, $data, $err);
                if (!$new) {
                    $errors[] = $err;
                    break;
                }
                // one document can only be stored once (it is moved), so only for a single new record
                if (($scope === 'folder' || count($targets) === 1) && !rights_manager_attach_file($kind, $new, (array) ($_FILES['document'] ?? array()), $err)) {
                    $warn = 'file';
                }
                $n += rights_manager_assign($kind, $scope, $scope === 'person' ? array($t) : $targets, $new, $err, $limit);
                if ($err !== '') {
                    $errors[] = $err;
                    break;
                }
            }
        }
        if (!$errors) {
            $back = $tab === 'faces' ? array('show' => $str($_POST['show'] ?? ''), 'person' => (int) $str($_POST['person'] ?? ''), 'folder' => (int) $str($_POST['folder'] ?? '')) : array();
            $go(array('tab' => $tab, 'done' => 'assigned', 'n' => $n, 'warn' => $warn) + $back);
        }
    } elseif ($action === 'rule_remove' || $action === 'rule_restore') {
        if (rights_manager_rule_set((int) $str($_POST['rule'] ?? ''), $action === 'rule_remove')) {
            $go(array('tab' => 'rules', 'done' => $action));
        }
        $errors[] = 'The rule was already changed.';
    } elseif ($action === 'expiry') {
        $date = rights_manager_date($str($_POST['expires'] ?? ''));
        $none = !empty($_POST['no_end']);
        $n    = 0;
        if ($date === null || ($date === '' && !$none)) {
            $errors[] = 'Enter a valid date or tick "no end date".';
        } else {
            foreach (array('consent', 'license') as $kind) {
                $n += rights_manager_set_expiry($kind, $ints($_POST[$kind] ?? array()), $none ? '' : $date);
            }
            $go(array('tab' => 'records', 'done' => 'expiry', 'n' => $n));
        }
    } elseif ($action === 'exempt' || $action === 'unexempt') {
        $reason = $str($_POST['reason'] ?? '');
        $refs   = $ints($_POST['resources'] ?? array());
        if (!$refs) {
            $errors[] = 'Select at least one resource.';
        } elseif ($action === 'exempt' && $reason === '') {
            $errors[] = 'Enter the reason why no consent is required.';
        } else {
            $n = rights_manager_set_exempt($refs, $action === 'exempt' ? $reason : '');
            $go(array('tab' => 'resources', 'done' => $action, 'n' => $n, 'status' => $str($_POST['status'] ?? ''), 'why' => $str($_POST['why'] ?? ''), 'folder' => (int) $str($_POST['folder'] ?? '')));
        }
    } elseif ($action === 'withdraw') {
        $kind = $str($_POST['kind'] ?? '') === 'person' ? 'person' : 'consent';
        $n    = rights_manager_withdraw($kind, $ints($_POST['targets'] ?? ''), $str($_POST['reason'] ?? ''));
        $go(array('tab' => $kind === 'person' ? 'people' : 'records', 'done' => 'withdrawn', 'n' => $n));
    } elseif ($action === 'withdraw_undo') {
        list($kind, $target) = array_pad(explode(':', $str($_POST['undo'] ?? ''), 2), 2, '');
        rights_manager_withdraw_undo($kind === 'person' ? 'person' : 'consent', (int) $target);
        $go(array('tab' => $kind === 'person' ? 'people' : 'records', 'done' => 'withdraw_undo'));
    } elseif (in_array($action, array('face_confirm', 'face_reject', 'face_name'), true) && $src['faces']) {
        $faces = $ints($_POST['faces'] ?? array());
        $back  = array('tab' => 'faces', 'show' => $str($_POST['show'] ?? '') === 'person' ? 'person' : ($action === 'face_name' ? 'unknown' : 'confirm'), 'person' => (int) $str($_POST['person'] ?? ''), 'folder' => (int) $str($_POST['folder'] ?? ''));
        if (!$faces) {
            $errors[] = 'Select at least one face.';
        } elseif ($action === 'face_confirm') {
            $go($back + array('done' => 'face_confirm', 'n' => rights_manager_confirm($faces)));
        } else {
            $node = 0;
            if ($action === 'face_name') {
                $node = rights_manager_find_person($str($_POST['name'] ?? ''), !empty($_POST['create']), $err);
                if ($err !== '') {
                    $errors[] = $err;
                }
            }
            if (!$errors) {
                list($n, $skipped) = rights_manager_name_faces($faces, $node);
                if ($n > 0 && !empty($_POST['then_assign'])) { // "Save name and assign consent": opens the window with the collections of these faces
                    $named = array_filter(rights_manager_faces_by_ref($faces), function ($f) use ($node) { return $f['node'] === $node; });
                    $in    = rights_manager_memberships(array_column($named, 'resource'));
                    $back  = array('tab' => 'faces', 'show' => 'person', 'person' => $node, 'assign' => implode(',', array_slice(array_unique(array_merge(array(), ...array_values($in))), 0, 100)) ?: '0');
                }
                $go($back + array('done' => $action, 'n' => $n, 'skipped' => $skipped));
            }
        }
    } elseif ($action === 'person_rename' && $src['faces']) {
        $person = (int) $str($_POST['person'] ?? '');
        if (rights_manager_rename_person($person, $str($_POST['new_name'] ?? ''), $err)) {
            $go(array('tab' => 'faces', 'show' => 'person', 'person' => $person, 'done' => 'renamed'));
        }
        $errors[] = $err;
    } elseif ($action === 'protect') {
        $new = array('free_groups' => $ints($_POST['free_groups'] ?? array()));
        foreach (array('download', 'share') as $what) {
            foreach (rights_manager_config()[$what] as $status => $mode) {
                $mode = $str($_POST[$what][$status] ?? '');
                $new[$what][$status] = in_array($mode, array('warn', 'block'), true) ? $mode : 'off';
            }
        }
        rights_manager_save_config($new);
        $text = function (array $modes) { return implode(', ', array_map(function ($s, $m) { return $s . ' = ' . $m; }, array_keys($modes), $modes)); };
        rights_manager_log('Settings: downloads: ' . $text($new['download']) . '; sharing: ' . $text($new['share']) . '; groups without limits: ' . (implode(', ', $new['free_groups']) ?: 'none'));
        $go(array('tab' => 'protect', 'done' => 'saved'));
    } elseif ($action === 'names') {
        $new = rights_manager_name_input($_POST);
        if (strpos($new['name_template'], '%name') === false) {
            $errors[] = 'The pattern must contain %name. Without it several files of a collection could get the same name.';
        } else {
            rights_manager_save_config($new);
            rights_manager_log('Settings: file names ' . ($new['name_on'] ? 'on' : 'off') . ', ' . $new['name_template']);
            $go(array('tab' => 'names', 'done' => 'saved', 'resource' => (int) $str($_POST['resource'] ?? '')));
        }
    } elseif ($action === 'notify') {
        $mode  = $str($_POST['notify'] ?? '');
        $users = mb_substr($str($_POST['notify_users'] ?? ''), 0, 1000);
        rights_manager_digest_users($users, $unknown);
        if ($unknown) {
            $errors[] = 'Unknown user name: ' . implode(', ', $unknown);
        } else {
            rights_manager_save_config(array('notify' => in_array($mode, array('daily', 'weekly', 'monthly'), true) ? $mode : 'off', 'notify_users' => $users));
            rights_manager_log('Settings: summary ' . rights_manager_config()['notify'] . ($users !== '' ? ' to ' . $users : ''));
            $go(array('tab' => 'settings', 'done' => 'saved'));
        }
    } elseif ($action === 'check') {
        rights_manager_start_full();
        $go(array('tab' => 'overview'));
    } elseif ($action === 'settings') {
        set_sysvar('rights_manager_days', (string) max(1, min(365, (int) $str($_POST['days'] ?? ''))));
        rights_manager_log('Settings: "expiring" = ' . rights_manager_days() . ' days before the end');
        rights_manager_start_full();
        $go(array('tab' => 'settings', 'done' => 'settings'));
    } elseif ($action === 'reset') {
        $reset_open = true;
        if ($str($_POST['reset_confirm'] ?? '') !== 'RESET') {
            $errors[] = 'Not reset: type RESET (capital letters) to confirm.';
        } else {
            rights_manager_reset();
            log_activity('Rights Manager: plugin reset', LOG_CODE_SYSTEM, null, null, null, null, null, null, $userref);
            $go(array('tab' => 'settings', 'done' => 'reset'));
        }
    }
}

$n        = (int) $str($_GET['n'] ?? '');
$messages = array(
    'assigned'     => $n > 0 ? $n . ' assignment(s) saved. The resources are being updated.' : 'Already assigned - nothing to change.',
    'rule_remove'  => 'Rule removed. Its links are being taken away; links made by hand stay.',
    'rule_restore' => 'Rule restored. The resources are being updated.',
    'expiry'       => 'New validity saved for ' . $n . ' record(s).',
    'exempt'       => $n . ' resource(s) marked: no consent required.',
    'unexempt'     => 'Mark removed from ' . $n . ' resource(s).',
    'withdrawn'    => $n > 0 ? 'Withdrawn: ' . $n . '. The resources are being updated.' : 'Already withdrawn - nothing to change.',
    'withdraw_undo' => 'The withdrawal was undone. The resources are being updated.',
    'face_confirm' => $n . ' face match(es) confirmed.',
    'face_reject'  => 'Name removed from ' . $n . ' face(s).',
    'face_name'    => $n . ' face(s) named and confirmed.',
    'renamed'      => 'Name saved. It is now shown in all resources of this person.',
    'saved'        => 'Settings saved.',
    'settings'     => 'Settings saved. All resources are being checked again.',
    'reset'        => 'The plugin was reset. Consents, licences and their links to resources were kept.',
);
$message = $messages[$str($_GET['done'] ?? '')] ?? '';
if ($str($_GET['warn'] ?? '') === 'file') {
    $errors[] = 'The assignment was saved, but the document was not accepted by ResourceSpace (file type or size). Add it under Consents and licences > Edit.';
}

if ((int) $str($_GET['skipped'] ?? '') > 0) {
    $errors[] = (int) $str($_GET['skipped']) . ' face(s) were not changed: you may not edit these resources.';
}

// Without a cron the daily check starts here
if (rights_manager_full_due()) {
    rights_manager_start_full();
}
$left     = rights_manager_left();
$rules    = rights_manager_rules();
$consents = rights_manager_records('consent');
$licenses = rights_manager_records('license');
$tree     = rights_manager_tree();
$link     = function (array $params) use ($self, $h) { return $h($self . '?' . http_build_query($params)); };
$nonce    = isset($CSP_nonce) ? ' nonce="' . $h($CSP_nonce) . '"' : '';
$ver      = function ($f) { return filemtime(dirname(__FILE__, 2) . '/assets/' . $f); };
$pager    = function ($total, $per, $page, array $params) use ($link) {
    $pages = (int) ceil($total / $per);
    if ($pages > 1) {
        echo '<p class="rm-pager">' . ($page > 1 ? '<a href="' . $link($params + array('page' => $page - 1)) . '">&lt; Previous</a> ' : '')
            . 'Page ' . $page . ' of ' . $pages . ($page < $pages ? ' <a href="' . $link($params + array('page' => $page + 1)) . '">Next &gt;</a>' : '') . '</p>';
    }
};
$choose   = function ($folder) use ($tree, $h) { ?>
    <select name="folder" aria-label="Collection"><option value="">Any collection</option><?php foreach ($tree as $ref => $node) { ?>
        <option value="<?php echo $ref; ?>"<?php echo $ref === $folder ? ' selected' : ''; ?>><?php echo str_repeat('&nbsp;&nbsp;', $node['depth']) . $h($node['name']); ?></option><?php } ?></select>
<?php };
$page     = max(1, (int) $str($_GET['page'] ?? ''));
$withdraw = function ($kind, $ref, $name, $gone) use ($h) {
    return $gone
        ? '<button type="submit" form="rm-undo" name="undo" value="' . $kind . ':' . (int) $ref . '">Undo withdrawal</button>'
        : '<button type="button" class="rm-withdraw" data-kind="' . $kind . '" data-ref="' . (int) $ref . '" data-name="' . $h($name) . '">Withdraw</button>';
};
$csv      = function (array $params) use ($plugin_url, $h) {
    $url = $plugin_url . '/pages/export.php?' . http_build_query($params);
    return '<span>Report: <a href="' . $h($url) . '" download>CSV</a> | <a href="' . $h($url . '&sep=semicolon') . '" download title="Separated by semicolons, for Excel in most European countries">CSV (;)</a></span>';
};

include '../../../include/header.php';
?>
<link rel="stylesheet" href="<?php echo $h($plugin_url . '/assets/rights.css?v=' . $ver('rights.css')); ?>">
<div class="BasicsBox rm-page" id="rm-page" data-url="<?php echo $h($plugin_url . '/pages/data.php'); ?>" data-left="<?php echo $left['rules'] + $left['resources']; ?>">
    <h1>Rights Manager</h1>
    <?php
    renderBreadcrumbs([
        ['title' => $lang['systemsetup'],   'href' => $baseurl_short . 'pages/admin/admin_home.php', 'menu' => true],
        ['title' => $lang['pluginmanager'], 'href' => $plugins_url],
        ['title' => 'Rights Manager'],
    ]);
    ?>

    <?php if ($message) { ?><div class="PageInformal"><?php echo $h($message); ?></div><?php } ?>
    <?php foreach ($errors as $e) { ?><div class="FormError"><?php echo $h($e); ?></div><?php } ?>
    <?php foreach (array('consent' => 'Consent Manager (consentmanager)', 'license' => 'License Manager (licensemanager)') as $k2 => $label) {
        if (!$src[$k2]) { ?>
            <div class="rm-note">The ResourceSpace plugin <b><?php echo $h($label); ?></b> is not active. Activate it in <a href="<?php echo $h($plugins_url); ?>">System &gt; Plugins</a> -
                Rights Manager stores its <?php echo $k2 === 'consent' ? 'consents' : 'licences'; ?> there. Until then they count as missing.</div>
        <?php }
    } ?>
    <?php if (!$src['faces']) { ?><div class="rm-note">The Faces plugin is not active (or not set up): the pages People and Faces are hidden, and the status does not look at faces.</div><?php } ?>
    <?php if ((string) ($GLOBALS['consent_expired_workflow_state'] ?? '') !== '' || (string) ($GLOBALS['license_expired_workflow_state'] ?? '') !== '') { ?>
        <div class="rm-note"><b>Automatic archiving is on</b> in Consent Manager or License Manager: when a record expires, ResourceSpace moves <b>all</b> resources linked to it to another workflow state -
            with rules this can be a whole collection, even when another valid consent exists.</div>
    <?php } ?>

    <div class="rm-work" id="rm-work" hidden><progress id="rm-progress"></progress> <span id="rm-work-text"></span></div>
    <form id="rm-token" hidden><?php generateFormToken('rights_manager_work'); ?></form>

    <nav class="rm-tabs">
        <?php foreach ($tabs as $k2 => $label) { ?><a href="<?php echo $link(array('tab' => $k2)); ?>"<?php echo $k2 === $tab ? ' class="rm-on" aria-current="page"' : ''; ?>><?php echo $h($label); ?></a><?php } ?>
    </nav>

<?php if ($tab === 'overview') {
    $counts  = rights_manager_counts();
    $total   = array_sum($counts);
    $today   = date('Y-m-d');
    $soon    = date('Y-m-d', strtotime('+' . rights_manager_days() . ' days'));
    $ending  = array_filter(array_merge($consents, $licenses), function ($r) use ($soon) { return $r['counts'] && $r['expires'] !== '' && $r['expires'] <= $soon; });
    usort($ending, function ($a, $b) { return strcmp($b['expires'], $a['expires']); });
    $why     = array();
    foreach (array('withdrawn', 'license_expired', 'consent_expired', 'no_license', 'unknown_face', 'no_consent', 'unconfirmed', 'not_scanned') as $code) {
        $why[$code] = (int) ps_value('SELECT COUNT(*) AS `value` FROM rights_manager_status WHERE FIND_IN_SET(?, reasons) > 0', array('s', $code), 0);
    }
    $checked = (int) rights_manager_var('checked', '0');
    ?>
    <div class="rm-tiles">
        <?php foreach (rights_manager_statuses() as $s => $d) { ?>
            <a class="rm-tile rm-t-<?php echo $s; ?>" href="<?php echo $link(array('tab' => 'resources', 'status' => $s)); ?>" title="<?php echo $h($d[1]); ?>">
                <b><?php echo number_format($counts[$s], 0, '.', ' '); ?></b><span><?php echo $h($d[0]); ?></span>
                <small><?php echo $total ? round(100 * $counts[$s] / $total) : 0; ?>%</small></a>
        <?php } ?>
    </div>
    <div class="rm-cols">
        <section class="rm-box"><h2>To do</h2>
            <?php if (!array_filter($why)) { ?><p>Nothing to do.</p><?php } ?>
            <table class="rm-table"><?php foreach (array_filter($why) as $code => $c) { ?>
                <tr><td><a href="<?php echo $link(array('tab' => 'resources', 'why' => $code)); ?>"><?php echo $h(rights_manager_reasons()[$code]); ?></a></td><td class="rm-num"><?php echo $c; ?> resource(s)</td></tr>
            <?php } ?></table>
            <form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?>
                <p>Last complete check: <?php echo $checked ? date('Y-m-d H:i', $checked) : 'never'; ?> <button type="submit" name="action" value="check">Check all now</button></p></form>
        </section>
        <section class="rm-box"><h2>Expired or ending within <?php echo rights_manager_days(); ?> days</h2>
            <?php if (!$ending) { ?><p>None.</p><?php } ?>
            <table class="rm-table"><?php foreach (array_slice($ending, 0, 20) as $r) { ?>
                <tr><td><?php echo rights_manager_kind_label($r['kind']); ?></td><td><?php echo $h($r['name']); ?></td><td><?php echo rights_manager_validity_html($r['expires']); ?></td></tr>
            <?php } ?></table>
            <?php if ($ending) { ?><p><a href="<?php echo $link(array('tab' => 'records', 'show' => 'ending')); ?>">Change validity (<?php echo count($ending); ?>)</a></p><?php } ?>
        </section>
    </div>

<?php } elseif ($tab === 'collections') {
    $cover = rights_manager_coverage();
    $by    = array();
    $own   = array(); // collection => people with a consent only for it
    foreach ($rules as $r) {
        if ($r['scope'] === 'folder') {
            $by[$r['target']][] = $r;
        } elseif ($r['folder'] > 0 && $src['faces'] && isset($consents[$r['record']])) {
            $own[$r['folder']][$r['target']] = true;
        }
    }
    $inside = rights_manager_inside();
    ?>
    <p>An assignment applies to the collection, everything below it and resources added later. <b>Licence</b>: covers the resources. <b>Consent for everyone</b>: covers every person in the pictures, for example the participants of an event who all signed. <b>Consent for selected people</b>: covers only these people, and only in this collection - for someone who agreed to something else here than at other sessions.</p>
    <fieldset class="rm-filter">
        <legend>Featured collections <small id="rm-tree-count"></small></legend>
        <label class="rm-search">Search featured collections <input type="text" id="rm-tree-filter" placeholder="Name or number" autocomplete="off"></label>
        <div class="rm-row">
            <span>Show only:</span>
            <label title="Collections with resources whose rights are not complete"><input type="checkbox" id="rm-only-open" autocomplete="off"> not fully covered</label>
            <label title="Collections you have ticked"><input type="checkbox" id="rm-only-ticked" autocomplete="off"> selected</label>
            <?php if ($inside) { ?><span>Tree: <button type="button" class="rm-link" id="rm-expand">open all</button> <button type="button" class="rm-link" id="rm-collapse">close all</button></span><?php } ?>
            <button type="button" class="rm-assign rm-right" id="rm-assign-folders" disabled>Assign to selected collections</button>
        </div>
    </fieldset>
    <div class="rm-scroll">
    <table class="rm-table rm-list rm-tree" id="rm-tree">
        <thead><tr><th class="rm-check"><input type="checkbox" id="rm-tree-all" aria-label="Select all" autocomplete="off"></th><th class="rm-folder-cell">Folder</th><th class="rm-num">Resources</th><th>Covered</th><th>Licences and consents</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tree as $ref => $node) {
            list($t, $ok) = $cover[$ref];
            $pct = $t ? (int) floor(100 * $ok / $t) : 0; ?>
            <tr data-ref="<?php echo $ref; ?>" data-path="<?php echo implode(',', $node['path']); ?>" data-label="<?php echo $h(rights_manager_folder_name($ref)); ?>"<?php echo $ok < $t ? ' data-open="1"' : ''; ?><?php echo $node['path'] ? ' hidden' : ''; ?>>
                <td class="rm-check"><input type="checkbox" class="rm-folder" value="<?php echo $ref; ?>" aria-label="<?php echo $h(rights_manager_folder_name($ref)); ?>" autocomplete="off"></td>
                <td class="rm-folder-cell" title="<?php echo $h($node['name'] . ' (#' . $ref . ')'); ?>"><div class="rm-node"><span class="rm-guides" style="width:<?php echo 18 * $node['depth']; ?>px"></span><?php
                if (isset($inside[$ref])) { ?><button type="button" class="rm-toggle" aria-expanded="false"><?php echo rights_manager_icon(true); ?><span><?php echo $h($node['name']); ?></span></button><small class="rm-inside"><?php echo $inside[$ref]; ?> inside</small><?php } else { ?><span class="rm-leaf"><?php echo rights_manager_icon(false); ?><span><?php echo $h($node['name']); ?></span></span><?php } ?></div></td>
                <td class="rm-num"><a href="<?php echo $link(array('tab' => 'resources', 'folder' => $ref)); ?>"><?php echo $t; ?></a></td>
                <td class="rm-cover"><?php if ($t) { ?><meter min="0" max="100" value="<?php echo $pct; ?>"></meter> <?php echo $pct; ?>%<?php } ?></td>
                <td><?php
                foreach (array_merge($node['path'], array($ref)) as $from) {
                    foreach ($by[$from] ?? array() as $r) {
                        $rec = ($r['kind'] === 'license' ? $licenses : $consents)[$r['record']] ?? null;
                        if ($rec) {
                            echo rights_manager_chip($rec, $from !== $ref ? ' <small>from ' . $h($tree[$from]['name']) . '</small>' : '');
                        }
                    }
                }
                if (isset($own[$ref])) { ?><button type="button" class="rm-assign rm-link" data-tab="person" data-folders="<?php echo $ref; ?>" data-label="<?php echo $h(rights_manager_folder_name($ref)); ?>">Consents of single people (<?php echo count($own[$ref]); ?>)</button><?php } ?></td>
                <td class="rm-act"><button type="button" class="rm-assign" data-folders="<?php echo $ref; ?>" data-label="<?php echo $h(rights_manager_folder_name($ref)); ?>">Assign</button></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
    </div>
    <p id="rm-tree-none" hidden>No collection matches.</p>
    <?php if (!$tree) { ?><p>There are no featured collections.</p><?php } ?>

<?php } elseif ($tab === 'resources') {
    $status = $str($_REQUEST['status'] ?? '');
    $why    = $str($_REQUEST['why'] ?? '');
    $folder = (int) $str($_REQUEST['folder'] ?? '');
    $one    = (int) $str($_GET['resource'] ?? '');
    $per    = 60;
    list($total, $rows) = rights_manager_resources($status, $why, $folder, $one, $page, $per);
    ?>
    <form method="get" action="<?php echo $h($self); ?>" class="rm-row">
        <input type="hidden" name="tab" value="resources">
        <select name="status" aria-label="Status"><option value="">Any status</option><?php foreach (rights_manager_statuses() as $s => $d) { ?>
            <option value="<?php echo $s; ?>"<?php echo $s === $status ? ' selected' : ''; ?>><?php echo $h($d[0]); ?></option><?php } ?></select>
        <select name="why" aria-label="Reason"><option value="">Any reason</option><?php foreach (rights_manager_reasons() as $s => $d) { ?>
            <option value="<?php echo $s; ?>"<?php echo $s === $why ? ' selected' : ''; ?>><?php echo $h($d); ?></option><?php } ?></select>
        <?php $choose($folder); ?>
        <input type="number" name="resource" min="1" value="<?php echo $one ?: ''; ?>" placeholder="Resource ID" aria-label="Resource ID">
        <button type="submit">Show</button> <span><?php echo $total; ?> resource(s)</span>
        <?php echo $csv(array('what' => 'resources', 'status' => $status, 'why' => $why, 'folder' => $folder)); ?>
    </form>
    <form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?>
        <input type="hidden" name="tab" value="resources"><input type="hidden" name="status" value="<?php echo $h($status); ?>">
        <input type="hidden" name="why" value="<?php echo $h($why); ?>"><input type="hidden" name="folder" value="<?php echo $folder; ?>">
        <div class="rm-row rm-box">
            <label><input type="checkbox" class="rm-all"> Select all on this page</label>
            <input type="text" name="reason" maxlength="255" placeholder="Reason, e.g. crowd, public figure" aria-label="Reason" list="rm-why">
            <datalist id="rm-why"><option value="Crowd / detail of a larger scene"><option value="Public figure in public role"><option value="Person cannot be recognised"><option value="Not a real person"></datalist>
            <button type="submit" name="action" value="exempt">No consent required</button>
            <button type="submit" name="action" value="unexempt">Remove this mark</button>
            <small>Applies to consents only - a missing or expired licence is still shown.</small>
        </div>
        <div class="rm-grid">
        <?php foreach ($rows as $r) {
            $thumb = rights_manager_thumb($r['resource']);
            $codes = array_filter(explode(',', (string) $r['reasons'])); ?>
            <div class="rm-card">
                <label><input type="checkbox" name="resources[]" value="<?php echo (int) $r['resource']; ?>"> #<?php echo (int) $r['resource']; ?></label>
                <a href="<?php echo $h($baseurl_short . 'pages/view.php?ref=' . (int) $r['resource']); ?>"><?php if ($thumb !== '') { ?><img loading="lazy" alt="" src="<?php echo $h($thumb); ?>"><?php } else { ?><span class="rm-noimg">No preview</span><?php } ?></a>
                <?php echo rights_manager_badge($r['status']); ?>
                <small><?php echo $h(implode(', ', array_map(function ($c) { return rights_manager_reasons()[$c] ?? $c; }, $codes))); ?><?php echo $r['exempt_reason'] !== null ? ' (' . $h($r['exempt_reason']) . ')' : ''; ?></small>
            </div>
        <?php } ?>
        </div>
    </form>
    <?php $pager($total, $per, $page, array('tab' => 'resources', 'status' => $status, 'why' => $why, 'folder' => $folder)); ?>

<?php } elseif ($tab === 'records') {
    $show  = $str($_GET['show'] ?? '');
    $soon  = date('Y-m-d', strtotime('+' . rights_manager_days() . ' days'));
    $used  = array('consent' => array(), 'license' => array());
    foreach (array('consent' => 'resource_consent', 'license' => 'resource_license') as $kind => $table) {
        if ($src[$kind]) {
            foreach (ps_query("SELECT $kind AS rec, COUNT(DISTINCT resource) AS c FROM $table GROUP BY $kind") as $r) {
                $used[$kind][(int) $r['rec']] = (int) $r['c'];
            }
        }
    }
    $list = array_filter(array_merge($consents, $licenses), function ($r) use ($show, $soon) { return $show !== 'ending' || ($r['expires'] !== '' && $r['expires'] <= $soon); });
    ?>
    <p>All records of Consent Manager and License Manager. Change the validity of many records at once here; contact data and documents are on the record's own page (Edit). <b>Withdraw</b> ends a consent at once; its validity can then only be changed after Undo withdrawal.</p>
    <p class="rm-row"><input type="text" id="rm-filter" placeholder="Search records" aria-label="Search records">
        <?php echo $show === 'ending' ? '<a href="' . $link(array('tab' => 'records')) . '">Show all</a>' : '<a href="' . $link(array('tab' => 'records', 'show' => 'ending')) . '">Only expired or ending soon</a>'; ?> <?php echo $csv(array('what' => 'records')); ?></p>
    <form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?>
        <input type="hidden" name="tab" value="records">
        <div class="rm-row rm-box"><label>Selected records valid until <input type="date" name="expires"></label> <label><input type="checkbox" name="no_end" value="1"> no end date</label>
            <button type="submit" name="action" value="expiry">Change validity</button></div>
        <table class="rm-table rm-list">
            <thead><tr><th><input type="checkbox" class="rm-all" aria-label="Select all"></th><th>Type</th><th>Name</th><th>Use</th><th>Validity</th><th>Document</th><th class="rm-num">Resources</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($list as $r) { ?>
                <tr data-name="<?php echo $h(mb_strtolower($r['name'])); ?>">
                    <td><input type="checkbox" name="<?php echo $r['kind']; ?>[]" value="<?php echo $r['ref']; ?>" aria-label="<?php echo $h($r['name']); ?>"></td>
                    <td><?php echo rights_manager_kind_label($r['kind']) . ' #' . $r['ref']; ?></td>
                    <td><?php echo $h($r['name']); ?><?php if (!$r['counts']) { ?> <small title="Rights given to others do not cover your own use">(outbound - not counted)</small><?php } ?></td>
                    <td><?php echo $h($r['usage']); ?></td>
                    <td><?php echo $r['withdrawn'] !== '' ? '<b>withdrawn ' . $h($r['withdrawn']) . '</b>' : rights_manager_validity_html($r['expires']); ?></td>
                    <td><?php echo $r['file'] !== '' ? 'yes' : '-'; ?></td>
                    <td class="rm-num"><?php echo $used[$r['kind']][$r['ref']] ?? 0; ?></td>
                    <td><a href="<?php echo $h($baseurl_short . 'plugins/' . ($r['kind'] === 'license' ? 'licensemanager' : 'consentmanager') . '/pages/edit.php?ref=' . $r['ref']); ?>">Edit</a> <?php echo $r['kind'] === 'consent' ? $withdraw('consent', $r['ref'], $r['name'], $r['withdrawn'] !== '') : ''; ?></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </form>

<?php } elseif ($tab === 'rules') {
    $log = ps_query('SELECT l.created, l.note, u.username, u.fullname FROM rights_manager_log l LEFT JOIN user u ON u.ref = l.user ORDER BY l.ref DESC LIMIT 200');
    ?>
    <p>Removing a rule takes away only the links it added; links made by hand stay. A removed rule can be restored.</p>
    <table class="rm-table rm-list">
        <thead><tr><th>Record</th><th>Validity</th><th>Applies to</th><th>Since</th><th></th></tr></thead>
        <tbody>
        <?php foreach (rights_manager_rules(true) as $r) {
            $rec = ($r['kind'] === 'license' ? $licenses : $consents)[$r['record']] ?? null; ?>
            <tr<?php echo $r['removed'] ? ' class="rm-removed"' : ''; ?>>
                <td><?php echo rights_manager_kind_label($r['kind']) . ' #' . $r['record'] . ' ' . $h($rec['name'] ?? '(deleted)'); ?></td>
                <td><?php echo $rec ? rights_manager_validity_html($rec['expires']) : '-'; ?></td>
                <td><?php echo $h(rights_manager_target_text($r)); ?><?php if (!$r['removed'] && !rights_manager_rule_resolvable($r)) { ?> <small>(cannot be checked now - existing links are kept)</small><?php } ?></td>
                <td><?php echo $h(substr((string) $r['created'], 0, 10)); ?></td>
                <td class="rm-act"><form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?><input type="hidden" name="tab" value="rules"><input type="hidden" name="rule" value="<?php echo $r['ref']; ?>">
                    <button type="submit" name="action" value="<?php echo $r['removed'] ? 'rule_restore' : 'rule_remove'; ?>"><?php echo $r['removed'] ? 'Restore' : 'Remove'; ?></button></form></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
    <h2>History</h2>
    <table class="rm-table rm-list"><thead><tr><th>Date</th><th>User</th><th>Change</th></tr></thead><tbody>
        <?php foreach ($log as $l) { ?><tr><td><?php echo $h($l['created']); ?></td><td><?php echo $h($l['fullname'] ?: $l['username']); ?></td><td class="rm-wrap"><?php echo $h($l['note']); ?></td></tr><?php } ?>
    </tbody></table>

<?php } elseif (in_array($tab, array('people', 'faces', 'protect', 'names'), true)) {
    include dirname(__FILE__, 2) . '/include/tab_' . $tab . '.php';
} else {
    $config = rights_manager_config(); ?>
    <form method="post" action="<?php echo $h($self); ?>" class="rm-box"><?php generateFormToken('rights_manager'); ?><input type="hidden" name="tab" value="settings">
        <label>A consent or licence is shown as <b>Expiring</b> <input type="number" name="days" min="1" max="365" value="<?php echo rights_manager_days(); ?>"> days before its end</label>
        <button type="submit" name="action" value="settings">Save</button>
    </form>
    <form method="post" action="<?php echo $h($self); ?>" class="rm-box"><?php generateFormToken('rights_manager'); ?><input type="hidden" name="tab" value="settings">
        <h2>Summary</h2>
        <p>One message with the numbers of blocked, incomplete and expiring resources, faces to check, and consents and licences that end. Sent by the ResourceSpace cron as a system message or e-mail, as each user has chosen. Nothing is sent when there is nothing to report.</p>
        <p class="rm-row"><label>Send <select name="notify"><?php foreach (array('off' => 'never', 'daily' => 'every day', 'weekly' => 'every week', 'monthly' => 'every 30 days') as $v => $label) { ?>
            <option value="<?php echo $v; ?>"<?php echo $v === $config['notify'] ? ' selected' : ''; ?>><?php echo $label; ?></option><?php } ?></select></label>
            <label>to <input type="text" name="notify_users" size="40" value="<?php echo $h($config['notify_users']); ?>" placeholder="all system administrators"></label>
            <small>User names separated by commas</small>
            <button type="submit" name="action" value="notify">Save</button></p>
    </form>
    <details class="rm-box"<?php echo $reset_open ? ' open' : ''; ?>>
        <summary>Reset plugin</summary>
        <p>Deletes the rules, the marks "no consent required", confirmed face matches, withdrawals, the calculated status, the history and the settings of Rights Manager. Consents, licences and their links to resources are data of ResourceSpace and stay - links added by rules can afterwards only be removed by hand.</p>
        <form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?><input type="hidden" name="tab" value="settings">
            <label>To confirm, type <b>RESET</b> <input type="text" name="reset_confirm" autocomplete="off" spellcheck="false"></label>
            <button type="submit" name="action" value="reset">Reset plugin</button>
        </form>
    </details>
<?php } ?>

<?php if ($tab === 'people' || $tab === 'records') { ?>
    <form method="post" id="rm-undo" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?><input type="hidden" name="action" value="withdraw_undo"><input type="hidden" name="tab" value="<?php echo $tab; ?>"></form>
    <dialog id="rm-withdraw" class="rm-dialog">
        <form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?><input type="hidden" name="tab" value="<?php echo $tab; ?>"><input type="hidden" name="kind" value=""><input type="hidden" name="targets" value="">
            <h2>Withdraw: <span id="rm-withdraw-name"></span></h2>
            <p><?php echo $tab === 'people'
                ? 'All resources with a face of this person become <b>Blocked</b>, also where a consent for everyone covers the collection. Consents assigned only to this person end.'
                : 'The consent ends now. Resources that no other valid consent covers become <b>Blocked</b>.'; ?> Existing external shares are not deleted.</p>
            <label class="rm-field">Reason (optional) <input type="text" name="reason" maxlength="255"></label>
            <p class="rm-row"><button type="submit" name="action" value="withdraw">Withdraw</button> <button type="button" id="rm-withdraw-cancel">Cancel</button></p>
        </form>
    </dialog>
<?php } ?>
<?php if (in_array($tab, array('collections', 'people', 'faces'), true)) {
    include dirname(__FILE__, 2) . '/include/dialog.php';
} ?>
</div>
<script<?php echo $nonce; ?> src="<?php echo $h($plugin_url . '/assets/rights.js?v=' . $ver('rights.js')); ?>"></script>
<?php
include '../../../include/footer.php';

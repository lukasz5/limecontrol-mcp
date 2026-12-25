<?php
// SPDX-License-Identifier: GPL-2.0-or-later
/** @var string $lang @var array $view @var array $surveys @var array $tokens @var array $changes @var string $endpoint @var string $assets @var string $csrf @var string $back @var callable $t */
$date = static function ($time) {
    return $time ? CHtml::tag('time', ['datetime' => gmdate('c', $time)], date('Y-m-d H:i', $time)) : '';
};
$form = $view['form'];
?><!doctype html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $t('title') ?></title>
<link rel="stylesheet" href="<?= CHtml::encode($assets . '/admin.css') ?>">
</head>
<body>
<header><p><?= $t('title') ?></p><a href="<?= CHtml::encode($back) ?>"><?= $t('back') ?></a></header>
<main>
<h1><?= $t('heading') ?></h1>
<p><?= $t('intro') ?></p>
<?php if (stripos($endpoint, 'https://') !== 0): ?><p class="notice warning"><?= $t('https') ?></p><?php endif; ?>
<?php if ($view['error'] !== ''): ?><p class="notice error" role="alert"><?= CHtml::encode($view['error']) ?></p><?php endif; ?>
<?php if ($view['token'] !== ''): ?>
<section class="notice success" role="status" aria-labelledby="new-token">
<h2 id="new-token"><?= $t('created') ?></h2>
<p><?= $t('created.once') ?></p>
<label for="token-value"><?= $t('token') ?></label>
<input id="token-value" class="code" readonly value="<?= CHtml::encode($view['token']) ?>">
</section>
<?php endif; ?>

<section aria-labelledby="connect">
<h2 id="connect"><?= $t('connect') ?></h2>
<label for="endpoint"><?= $t('endpoint') ?></label>
<input id="endpoint" class="code" readonly value="<?= CHtml::encode($endpoint) ?>">
<p><?= $t('connect.header') ?> <code>Authorization: Bearer lcmcp_…</code></p>
<p class="hint"><?= $t('connect.fallback') ?></p>
</section>

<section aria-labelledby="tokens">
<h2 id="tokens"><?= $t('tokens') ?></h2>
<?php if (!$tokens): ?><p><?= $t('tokens.none') ?></p><?php else: ?>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $t('name') ?></th><th scope="col"><?= $t('level') ?></th><th scope="col"><?= $t('surveys') ?></th><th scope="col"><?= $t('minimum.short') ?></th><th scope="col"><?= $t('expires') ?></th><th scope="col"><?= $t('used') ?></th><th scope="col"><?= $t('action') ?></th></tr></thead>
<tbody>
<?php foreach ($tokens as $token): ?>
<tr>
<th scope="row"><?= CHtml::encode($token['name']) ?></th>
<td><?= $t('level.' . $token['level']) ?><?= $token['drafts'] ? '<br><strong>' . $t('drafts.short') . '</strong>' : '' ?></td>
<td><?= CHtml::encode(implode(', ', $token['surveys'])) ?></td>
<td><?= $token['minimum'] ?></td>
<td><?= $token['expires'] ? $date($token['expires']) . ($token['expires'] <= time() ? ' <strong>' . $t('expired') . '</strong>' : '') : $t('days.0') ?></td>
<td><?= $token['last_used'] ? $date($token['last_used']) : $t('never') ?></td>
<td><form method="post"><?= $csrf ?><button class="danger" name="revoke" value="<?= $token['id'] ?>" aria-label="<?= $t('revoke.name', ['name' => $token['name']]) ?>"><?= $t('revoke') ?></button></form></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>

<section aria-labelledby="create">
<h2 id="create"><?= $t('create') ?></h2>
<form method="post">
<?= $csrf ?>
<label for="name"><?= $t('name') ?></label>
<input id="name" name="name" required maxlength="100" value="<?= CHtml::encode($form['name']) ?>" aria-describedby="name-hint">
<p class="hint" id="name-hint"><?= $t('name.hint') ?></p>
<fieldset><legend><?= $t('level') ?></legend>
<?php foreach ([1, 2, 3, 4] as $level): ?>
<label class="choice"><input type="radio" name="level" value="<?= $level ?>"<?= $form['level'] === $level ? ' checked' : '' ?>><span><strong><?= $t('level.' . $level) ?></strong><br><?= $t('level.' . $level . '.hint') ?></span></label>
<?php endforeach; ?>
</fieldset>
<fieldset><legend><?= $t('drafts') ?></legend>
<label class="choice"><input type="checkbox" name="drafts" value="1"<?= $form['drafts'] ? ' checked' : '' ?>><span><strong><?= $t('drafts.allow') ?></strong><br><?= $t('drafts.hint') ?></span></label>
</fieldset>
<fieldset><legend><?= $t('surveys') ?></legend>
<?php if (!$surveys): ?><p><?= $t('surveys.none') ?></p><?php endif; ?>
<div class="surveys">
<?php foreach ($surveys as $sid => $survey): ?>
<label class="choice"><input type="checkbox" name="surveys[]" value="<?= $sid ?>"<?= in_array($sid, $form['surveys'], true) ? ' checked' : '' ?>><span><?= CHtml::encode($survey['title']) ?> <small>(<?= $sid ?><?= $survey['active'] ? '' : ', ' . $t('inactive') ?>)</small></span></label>
<?php endforeach; ?>
</div>
</fieldset>
<label for="minimum"><?= $t('minimum') ?></label>
<input id="minimum" name="minimum" type="number" min="1" max="1000" required value="<?= $form['minimum'] ?>" aria-describedby="minimum-hint">
<p class="hint" id="minimum-hint"><?= $t('minimum.hint') ?></p>
<label for="days"><?= $t('expires') ?></label>
<select id="days" name="days">
<?php foreach (LcmcpAdmin::DAYS as $days): ?><option value="<?= $days ?>"<?= $form['days'] === $days ? ' selected' : '' ?>><?= $t('days.' . $days) ?></option><?php endforeach; ?>
</select>
<p class="notice warning"><?= $t('privacy') ?></p>
<button><?= $t('create') ?></button>
</form>
</section>

<section aria-labelledby="changes">
<h2 id="changes"><?= $t('changes') ?></h2>
<?php if (!$changes): ?><p><?= $t('changes.none') ?></p><?php else: ?>
<div class="scroll"><table>
<thead><tr><th scope="col"><?= $t('changes.when') ?></th><th scope="col"><?= $t('token') ?></th><th scope="col"><?= $t('changes.survey') ?></th><th scope="col"><?= $t('changes.what') ?></th><th scope="col"><?= $t('changes.detail') ?></th></tr></thead>
<tbody>
<?php foreach ($changes as $change): ?>
<tr><td><?= $date((int)$change['at']) ?></td><td><?= CHtml::encode($change['token_name']) ?></td><td><?= (int)$change['sid'] ?></td><td><?= $t('do.' . $change['action']) ?></td><td><?= CHtml::encode($change['detail']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>
</main>
</body>
</html>

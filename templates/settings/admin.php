<?php
/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** @var array $_ */
$capabilities = $_['capabilities'];
?>
<div class="section chronos-settings">
	<h2><?php p($l->t('Chronos')); ?></h2>
	<p class="settings-hint">
		<?php p($l->t('Chronos delegates all heavy work to a local tool. Nothing is uploaded to an external service.')); ?>
	</p>

	<form method="post" action="<?php p($_['saveUrl'] ?? ''); ?>" class="chronos-settings__form">
		<input type="hidden" name="requesttoken" value="<?php p($_['requestToken'] ?? ''); ?>">

		<p>
			<label for="chronos-ffmpeg"><?php p($l->t('ffmpeg binary')); ?></label><br>
			<input id="chronos-ffmpeg" type="text" name="ffmpegPath" value="<?php p($_['ffmpegPath']); ?>" placeholder="ffmpeg">
			<span class="settings-hint"><?php p($l->t('Absolute path or a binary found in PATH. Leave empty to disable server rendering.')); ?></span>
		</p>

		<p>
			<label for="chronos-folder"><?php p($l->t('Film folder')); ?></label><br>
			<input id="chronos-folder" type="text" name="filmFolder" value="<?php p($_['filmFolder']); ?>" placeholder="/Chronos/Filme">
		</p>

		<p>
			<label for="chronos-exapp"><?php p($l->t('Chronos Engine URL (optional)')); ?></label><br>
			<input id="chronos-exapp" type="url" name="exappUrl" value="<?php p($_['exappUrl']); ?>" placeholder="http://chronos-engine:8734">
		</p>

		<p>
			<label for="chronos-exapp-token"><?php p($l->t('Engine token')); ?></label><br>
			<input id="chronos-exapp-token" type="password" name="exappToken" value="" autocomplete="new-password"
				placeholder="<?php p($_['hasExappToken'] ? $l->t('A token is stored') : $l->t('Optional')); ?>">
		</p>

		<button type="submit" class="button primary"><?php p($l->t('Save')); ?></button>
	</form>

	<h3><?php p($l->t('Server status')); ?></h3>
	<table class="grid">
		<tr><th><?php p($l->t('Feature')); ?></th><th><?php p($l->t('Available')); ?></th></tr>
		<tr><td>ffmpeg</td><td><?php p($capabilities['ffmpeg'] ? $l->t('yes') : $l->t('no')); ?></td></tr>
		<tr><td>AppAPI engine</td><td><?php p($capabilities['exapp'] ? $l->t('yes') : $l->t('no')); ?></td></tr>
		<tr><td>Recognize</td><td><?php p($capabilities['recognize'] ? $l->t('yes') : $l->t('no')); ?></td></tr>
		<tr><td>Memories</td><td><?php p($capabilities['memories'] ? $l->t('yes') : $l->t('no')); ?></td></tr>
		<tr><td>libsodium</td><td><?php p($capabilities['sodium'] ? $l->t('yes') : $l->t('no')); ?></td></tr>
	</table>
	<p class="settings-hint">
		<?php p($l->t('Back up the Chronos master key together with the database. Without it, sealed capsules can never be opened again.')); ?>
	</p>
</div>

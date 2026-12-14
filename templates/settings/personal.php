<?php
/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** @var array $_ */
?>
<div class="section chronos-settings">
	<h2><?php p($l->t('Chronos')); ?></h2>

	<form method="post" action="<?php p($_['saveUrl'] ?? ''); ?>" class="chronos-settings__form">
		<input type="hidden" name="requesttoken" value="<?php p($_['requestToken'] ?? ''); ?>">

		<p>
			<input id="chronos-reduce" type="checkbox" name="reduceEffects" value="1" <?php if ($_['reduceEffects']) {
				p('checked');
			} ?>>
			<label for="chronos-reduce"><?php p($l->t('Reduce motion and effects')); ?></label>
		</p>

		<p>
			<input id="chronos-sound" type="checkbox" name="soundEnabled" value="1" <?php if ($_['soundEnabled']) {
				p('checked');
			} ?>>
			<label for="chronos-sound"><?php p($l->t('Play music in the preview')); ?></label>
		</p>

		<p>
			<label for="chronos-length"><?php p($l->t('Default film length')); ?></label>
			<select id="chronos-length" name="defaultFilmLength">
				<option value="30" <?php if ($_['defaultFilmLength'] === 30) {
					p('selected');
				} ?>>30 s</option>
				<option value="60" <?php if ($_['defaultFilmLength'] === 60) {
					p('selected');
				} ?>>60 s</option>
				<option value="180" <?php if ($_['defaultFilmLength'] === 180) {
					p('selected');
				} ?>>180 s</option>
			</select>
		</p>

		<p class="settings-hint">
			<?php p($l->t('Rendered films are stored in %s.', [$_['filmFolder']])); ?>
		</p>

		<button type="submit" class="button primary"><?php p($l->t('Save')); ?></button>
	</form>
</div>

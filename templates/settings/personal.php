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

		<input type="hidden" name="yearFilmForm" value="1">
		<p>
			<input id="chronos-yearfilm" type="checkbox" name="yearFilmEnabled" value="1" <?php if (!empty($_['yearFilm']['enabled'])) {
				p('checked');
			} ?>>
			<label for="chronos-yearfilm"><?php p($l->t('Make my year in review film automatically')); ?></label>
		</p>
		<p class="settings-hint" id="chronos-yearfilm-hint">
			<?php p($l->t('Once a year Chronos turns your own photos and videos of that year into a film and tells you when it is ready. Nothing leaves this server.')); ?>
		</p>
		<p>
			<label for="chronos-yearfilm-day"><?php p($l->t('Make it on')); ?></label>
			<input id="chronos-yearfilm-day" type="number" name="yearFilmDay" min="1" max="31" inputmode="numeric" style="width: 5em"
				aria-describedby="chronos-yearfilm-hint"
				value="<?php p((string)($_['yearFilm']['day'] ?? 15)); ?>">
			<label class="hidden-visually" for="chronos-yearfilm-month"><?php p($l->t('Month')); ?></label>
			<select id="chronos-yearfilm-month" name="yearFilmMonth">
				<?php for ($m = 1; $m <= 12; $m++) { ?>
					<option value="<?php p((string)$m); ?>" <?php if ((int)($_['yearFilm']['month'] ?? 12) === $m) {
						p('selected');
					} ?>><?php p($_['monthNames'][$m] ?? (string)$m); ?></option>
				<?php } ?>
			</select>
		</p>

		<p class="settings-hint">
			<?php p($l->t('Rendered films are stored in %s.', [$_['filmFolder']])); ?>
		</p>

		<button type="submit" class="button primary"><?php p($l->t('Save')); ?></button>
	</form>
</div>

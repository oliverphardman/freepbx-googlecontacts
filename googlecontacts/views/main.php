<?php $escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); ?>
<div class="container-fluid">
	<h1><?= _('Google Contacts Sync') ?></h1>
	<?php if ($flash !== null): ?>
		<div class="alert alert-<?= $escape($flash['type']) ?>"><?= $escape($flash['message']) ?></div>
	<?php endif; ?>
	<div class="well well-info">
		<?= _('Each connected account is copied, one way, into an external Contact Manager group. Everyone who uses this PBX can see that group.') ?>
	</div>

	<h2><?= _('Accounts') ?></h2>
	<table class="table table-striped">
		<thead>
			<tr><th><?= _('Account') ?></th><th><?= _('Syncs into') ?></th><th><?= _('Last sync') ?></th><th><?= _('Problem') ?></th><th><?= _('Actions') ?></th></tr>
		</thead>
		<tbody>
		<?php foreach ($accounts as $account): ?>
			<tr>
				<td><?= $escape($account->email) ?></td>
				<td>
					<form method="post" action="config.php?display=googlecontacts" class="form-inline">
						<input type="hidden" name="action" value="group">
						<input type="hidden" name="id" value="<?= $account->id ?>">
						<select class="form-control" name="group" aria-label="<?= $escape(_('Syncs into')) ?>">
							<option value="0"><?= $escape(sprintf(_('New group: Google: %s'), $account->email)) ?></option>
							<?php foreach ($groups as $groupId => $name): ?>
								<option value="<?= $groupId ?>"<?= $groupId === $account->groupId ? ' selected' : '' ?>><?= $escape($name) ?></option>
							<?php endforeach; ?>
						</select>
						<button type="submit" class="btn btn-default btn-sm"><?= _('Change') ?></button>
					</form>
				</td>
				<td><?= $account->lastSync === null ? _('Never') : $escape(date('Y-m-d H:i:s T', $account->lastSync)) ?></td>
				<td><?= $escape($account->lastError) ?></td>
				<td>
					<form method="post" action="config.php?display=googlecontacts">
						<input type="hidden" name="action" value="disconnect">
						<input type="hidden" name="id" value="<?= $account->id ?>">
						<button type="submit" class="btn btn-danger btn-sm" onclick="return confirm(<?= $escape(json_encode(_('Disconnect this account and remove the contacts it synced?'))) ?>)"><?= _('Disconnect') ?></button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ($redirectProblem !== null): ?>
		<div class="alert alert-warning"><?= $escape($redirectProblem) ?></div>
	<?php endif; ?>
	<form method="post" action="config.php?display=googlecontacts" class="form-group">
		<button type="submit" class="btn btn-primary" name="action" value="connect"<?= !$configured || $redirectUri === null ? ' disabled' : '' ?>><i class="fa fa-google"></i> <?= _('Connect a Google account') ?></button>
		<button type="submit" class="btn btn-default" name="action" value="sync"<?= $accounts === [] ? ' disabled' : '' ?>><i class="fa fa-refresh"></i> <?= _('Sync now') ?></button>
	</form>

	<h2><?= _('Google settings') ?></h2>
	<p><a href="https://console.cloud.google.com/auth" target="_blank" rel="noopener noreferrer"><?= _('Create your OAuth client in the Google Cloud console') ?> <i class="fa fa-external-link"></i></a></p>
	<?php if ($redirectUri !== null): ?>
		<p><?= _('Authorised redirect URI for your Google OAuth client:') ?> <code><?= $escape($redirectUri) ?></code></p>
	<?php endif; ?>
	<form method="post" action="config.php?display=googlecontacts">
		<input type="hidden" name="action" value="settings">
		<div class="form-group">
			<label for="clientId"><?= _('Client ID') ?></label>
			<input class="form-control" type="text" id="clientId" name="clientId" value="<?= $escape($clientId) ?>" autocomplete="off">
		</div>
		<div class="form-group">
			<label for="clientSecret"><?= _('Client secret') ?></label>
			<input class="form-control" type="password" id="clientSecret" name="clientSecret" autocomplete="new-password" placeholder="<?= $hasClientSecret ? $escape(_('Saved. Leave blank to keep it.')) : '' ?>">
		</div>
		<div class="form-group">
			<label for="domain"><?= _('Only allow accounts from this Workspace domain') ?></label>
			<input class="form-control" type="text" id="domain" name="domain" value="<?= $escape($domain) ?>" placeholder="example.com">
			<p class="help-block"><?= _('Leave blank to allow any Google account.') ?></p>
		</div>
		<div class="form-group">
			<label for="interval"><?= _('Sync every') ?></label>
			<select class="form-control" id="interval" name="interval">
				<?php foreach ($intervals as $minutes): ?>
					<option value="<?= $minutes ?>"<?= $minutes === $interval ? ' selected' : '' ?>><?= $escape($minutes < 60 ? sprintf(_('%d minutes'), $minutes) : sprintf(ngettext('%d hour', '%d hours', intdiv($minutes, 60)), intdiv($minutes, 60))) ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="form-group">
			<label><input type="checkbox" name="smsOnMobile" value="1"<?= $smsOnMobile ? ' checked' : '' ?>> <?= _('Enable SMS on Cell numbers by default') ?></label>
			<p class="help-block"><?= _('Applies from the next sync.') ?></p>
		</div>
		<div class="form-group">
			<button type="submit" class="btn btn-primary"><?= _('Save') ?></button>
		</div>
	</form>
</div>

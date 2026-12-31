{block name="title" prepend}{$LNG.lm_options}{/block}
{block name="content"}
<form action="game.php?page=settings" method="post">
<input type="hidden" name="mode" value="send">
	<table>
	<tbody>
		{if $showAdminLink}
		<tr>
			<th colspan="2">{$LNG.op_admin_title_options}</th>
		</tr>
		<tr>
			<td>{$LNG.op_admin_planets_protection}</td>
			<td><input name="adminprotection" type="checkbox" value="1" {if $adminProtection > 0}checked="checked"{/if}></td>
		</tr>
		{/if}
		<tr>
			<th colspan="2">{$LNG.op_user_data}</th>
		</tr>
		<tr>
			<td>{$LNG.lm_universe_switch}</td>
			<td><a href="game.php?page=universeSwitch">{$LNG.us_title}</a></td>
		</tr>
		<tr>
			<td width="50%">{$LNG.op_username}</td>
	    <td width="50%" style="height:22px;">{if $changeNickTime < 0 && !$isHiveKeychainAct}<input name="username" size="20" value="{$username}" type="text">{else}{$username}{/if}</td>
	</tr>
	<tr>
	    <td>{$LNG.op_old_pass}</td>
	    <td><input name="password" size="20" type="password" class="autocomplete"></td>
	</tr>
	<tr>
	    <td>{$LNG.op_new_pass}</td>
	    <td><input name="newpassword" size="20" maxlength="40" type="password" class="autocomplete"></td>
	</tr>
	<tr>
	    <td>{$LNG.op_repeat_new_pass}</td>
	    <td><input name="newpassword2" size="20" maxlength="40" type="password" class="autocomplete"></td>
	</tr>
	<tr>
	    <td><a title="{$LNG.op_email_adress_descrip}">{$LNG.op_email_adress}</a></td>
	    <td>{if !$isHiveKeychainAct}<input name="email" maxlength="64" size="20" value="{$email}" type="text">{else}{$email}{/if}</td>
	</tr>
	<tr>
	    <td style="height:22px;">{$LNG.op_permanent_email_adress}</td>
	    <td>{$permaEmail}</td>
	</tr>
	<tr>
	    <td style="height:22px;">{$LNG.op_hive_account}</td>
		<td>
			<input id="hiveAccount" name="hiveAccount" maxlength="16" size="16" value="{$hiveAccount}" placeholder="⬇⬇⬇⬇⬇" readonly>
			<input id="hivesign" name="hivesign" type="hidden">
			<button type="button" onclick="HiveKeychainLogin()" class="login-button button_standard" title="{$LNG.op_link_hive_account}">{$LNG.op_link_hive_account}</button>
			{if $hiveCanHiveSigner && $hiveSignerUrl}
			<a class="login-button button_standard" href="{$hiveSignerUrl|escape:'html'}" title="{$LNG.op_hive_link_hivesigner}">{$LNG.op_hive_link_hivesigner}</a>
			{/if}
		</td>
	</tr>
	{if $hiveNeedsUpgrade}
	<tr id="hive-upgrade">
		<th colspan="2">{$LNG.op_hive_upgrade_title}</th>
	</tr>
	<tr>
		<td colspan="2">
			<p>{$LNG.op_hive_upgrade_intro}</p>
			<ol>
				<li>{$LNG.op_hive_upgrade_step_keychain}</li>
				<li>{$LNG.op_hive_upgrade_step_hivesigner}</li>
				<li>{$LNG.op_hive_upgrade_step_create}</li>
			</ol>
			<p><small>{$LNG.op_hive_upgrade_keep_playing}</small></p>
			{if $hiveCreatePending}
			{if $hiveCreatePending.status == 'approved'}
			<p><strong>{$LNG.op_hive_create_approved}</strong> (@{$hiveCreatePending.desired_name|escape:'html'})</p>
			{else}
			<p><strong>{$LNG.op_hive_create_pending}</strong> (@{$hiveCreatePending.desired_name|escape:'html'})</p>
			{/if}
			{elseif $hiveCreateAvailable}
			{if $hiveCreateRejected}
			<p class="hive-create-rejected"><strong>{$LNG.op_hive_create_rejected}</strong> (@{$hiveCreateRejected.desired_name|escape:'html'}){if $hiveCreateRejected.reject_reason} — {$hiveCreateRejected.reject_reason|escape:'html'}{/if}</p>
			{/if}
			<div style="margin-top:0.75em">
				<label for="desiredHiveName">{$LNG.op_hive_create_label}</label>
				<input id="desiredHiveName" name="desiredHiveName" form="hive-create-request" maxlength="16" size="16" type="text" autocomplete="off">
				<button type="submit" form="hive-create-request" class="login-button button_standard">{$LNG.op_hive_create_submit}</button>
				<br><small>{$LNG.op_hive_create_help}</small>
			</div>
			{/if}
		</td>
	</tr>
	{/if}
	<tr>
		<td style="height:22px;">{$LNG.op_deposit_pizza}</td>
		<td>
			<button type="button" onclick="DepositPizzaTokens('{$hiveAccount}', '{$universe}', '{$depositWallet}')" class="login-button button_standard" title="{$LNG.op_deposit_pizza}"{if $disableDepositButton} disabled{/if}>{$LNG.op_deposit_pizza}</button>
			<br><small>{$LNG.op_pizza_pizzabits_ratio}</small>
		</td>
	</tr>
	<tr>
		<td><a title="{if $hiveIdentityPublic}{$LNG.op_public_message_hive}{else}{$LNG.op_public_message_desc}{/if}">{$LNG.op_public_message}</a></td>
		<td>
			<textarea name="publicMessage" rows="5" style="width:100%">{$publicMessage|escape:'html'}</textarea>
			{if $hiveIdentityPublic}<br><small>{$LNG.op_public_message_hive}</small>{/if}
		</td>
	</tr>
		<tr>
			<th colspan="2">{$LNG.op_general_settings}</th>
		</tr>
		<tr>
			<td>{$LNG.op_push_notifications}</td>
			<td>
				<input id="pushAlerts" name="pushAlerts" type="checkbox" value="1"{if $pushAlerts == 1} checked="checked"{/if}>
				<br><small class="push-settings-hint">{$LNG.op_push_hint}</small>
				<small id="pushAlertsError" class="push-settings-hint" hidden
					data-msg-denied="{$LNG.op_push_error_denied|escape:'html'}"
					data-msg-failed="{$LNG.op_push_error_failed|escape:'html'}"></small>
				{if !$pushConfigured}<br><small class="push-settings-hint">{$LNG.op_push_not_configured}</small>{/if}
			</td>
		</tr>
		<tr id="pwa-install-settings" hidden>
			<td>{$LNG.op_install_app_title}</td>
			<td>
				{$LNG.op_install_app_desc|sprintf:$game_name|escape:'html'}
				<p data-pwa-settings-instructions hidden></p>
				<button type="button" id="pwa-install-settings-btn" class="button" hidden>{$LNG.pwa_install_button}</button>
			</td>
		</tr>
		<tr>
			<td>{$LNG.whats_new_settings_label}</td>
			<td><a href="game.php?page=whatsNew">{$LNG.whats_new_settings_link}</a></td>
		</tr>
		<tr>
			<td>{$LNG.op_timezone}</td>
			<td>
				<details id="timezone-details">
					<summary>{$timezone}</summary>
					<select name="timezone" id="timezone-select">
						<option value="{$timezone|escape:'html'}" selected>{$timezone}</option>
					</select>
				</details>
			</td>
		</tr>
		{if $Selectors.lang|count > 1}
		<tr>
			<td>{$LNG.op_lang}</td>
			<td>{html_options name=language options=$Selectors.lang selected=$userLang}</td>
		</tr>
		{/if}
		<tr>
			<td>{$LNG.number_format_label}</td>
			<td>
				<select name="number_format">
					<option value="auto"{if $numberFormat == 'auto'} selected{/if}>{$LNG.number_format_auto}</option>
					<option value="eu"{if $numberFormat == 'eu'} selected{/if}>{$LNG.number_format_eu}</option>
				</select>
			</td>
		</tr>
		<tr>
			<td>{$LNG.op_sort_planets_by}</td>
			<td>{html_options name=planetSort options=$Selectors.Sort selected=$planetSort}</td>
		</tr>
		<tr>
			<td>{$LNG.op_sort_kind}</td>
			<td>
				{html_options name=planetOrder options=$Selectors.SortUpDown selected=$planetOrder}
			</td>
		</tr>
		{if $Selectors.Skins|count > 1}
		<tr>
			<td>{$LNG.op_skin_example}</td>
			<td>{html_options options=$Selectors.Skins selected=$theme name="theme" id="theme"}</td>
		</tr>
		{/if}
		<tr>
			<td>{$LNG.op_active_build_messages}</td>
			<td><input name="queueMessages" type="checkbox" value="1" {if $queueMessages == 1}checked="checked"{/if}></td>
		</tr>
		<tr>
			<td>{$LNG.op_active_spy_messages_mode}</td>
			<td><input name="spyMessagesMode" type="checkbox" value="1" {if $spyMessagesMode == 1}checked="checked"{/if}></td>
		</tr>
		<tr>
			<td>{$LNG.op_block_pm}</td>
			<td><input name="blockPM" type="checkbox" value="1" {if $blockPM == 1}checked="checked"{/if}></td>
		</tr>
		<tr>
			<th colspan="2">{$LNG.op_galaxy_settings}</th>
		</tr>
		<tr>
			<td><a title="{$LNG.op_spy_probes_number_descrip}">{$LNG.op_spy_probes_number}</a></td>
			<td><input name="spycount" size="{$spycount|count_characters + 3}" value="{$spycount}" type="int"></td>
		</tr>
		<tr>
			<td>{$LNG.op_max_fleets_messages}</td>
			<td><input name="fleetactions" maxlength="2" size="{$fleetActions|count_characters + 2}" value="{$fleetActions}" type="int"></td>
		</tr>
		<tr>
			<th>{$LNG.op_shortcut}</th>
			<th>{$LNG.op_show}</th>
		</tr>
		<tr>
			<td><img src="{$dpath}img/e.gif" alt="">{$LNG.op_spy}</td>
			<td><input name="galaxySpy" type="checkbox" value="1" {if $galaxySpy == 1}checked="checked"{/if}></td>
		</tr>
		<tr>
			<td><img src="{$dpath}img/m.gif" alt="">{$LNG.op_write_message}</td>
			<td><input name="galaxyMessage" type="checkbox" value="1" {if $galaxyMessage == 1}checked="checked"{/if}></td>
		</tr>
		<tr>
			<td><img src="{$dpath}img/b.gif" alt="">{$LNG.op_add_to_buddy_list}</td>
			<td><input name="galaxyBuddyList" type="checkbox" value="1" {if $galaxyBuddyList == 1}checked="checked"{/if}></td>
		</tr>
		<tr>
			<td><img src="{$dpath}img/r.gif" alt="">{$LNG.op_missile_attack}</td>
			<td><input name="galaxyMissle" type="checkbox" value="1" {if $galaxyMissle == 1}checked="checked"{/if}></td>
		</tr>
		<tr>
			<th colspan="2">{$LNG.op_vacation_delete_mode}</th>
		</tr>
		<tr>
			<td><a title="{$LNG.op_activate_vacation_mode_descrip}">{$LNG.op_activate_vacation_mode}</a></td>
			<td><input name="vacation" type="checkbox" value="1"></td>
		</tr>
		<tr>
			<td><a title="{$LNG.op_dlte_account_descrip}">{$LNG.op_dlte_account}</a></td>
			<td><input name="delete" type="checkbox" value="1" {if $delete > 0}checked="checked"{/if}></td>
		</tr>
		{if $smarty.const.MODULE_BANNER|isModuleAvailable}
		<tr>
			<th colspan="3">{$LNG.ov_userbanner}</th>
		</tr>
		<tr>
			<td colspan="3">
				<details id="userbanner-details">
					<summary>{$LNG.ov_userbanner}</summary>
					<img data-src="userpic.php?id={$userid}" alt="" width="590" height="95" id="userpic" class="userpic" loading="lazy"><br><br>
					<table>
						<tr>
							<td class="transparent">HTML:</td>
							<td class="transparent"><input type="text" value='<a href="{if $ref_active && $referralLink}{$referralLink|escape:'html'}{else}{$SELF_URL}{/if}"><img src="{$SELF_URL}userpic.php?id={$userid}"></a>' readonly="readonly" style="width:100%;max-width:450px;"></td>
						</tr>
						<tr>
							<td class="transparent">BBCode:</td>
							<td class="transparent"><input type="text" value="[url={if $ref_active && $referralLink}{$referralLink|escape:'html'}{else}{$SELF_URL}{/if}][img]{$SELF_URL}userpic.php?id={$userid}[/img][/url]" readonly="readonly" style="width:100%;max-width:450px;"></td>
						</tr>
					</table>
				</details>
			</td>
		</tr>
		{/if}
		{if $ref_active && $referralLink}
		<tr>
			<th colspan="2">{$LNG.op_referral_link}</th>
		</tr>
		<tr>
			<td colspan="2">
				<input type="text" id="referral-link" value="{$referralLink|escape}" readonly="readonly" style="width:70%; max-width:450px;">
				<button type="button" id="copy-referral-link">{$LNG.op_copy_referral_link}</button>
				<span id="referral-link-copied" hidden>{$LNG.op_referral_link_copied}</span>
			</td>
		</tr>
		{/if}
		<tr>
			<td colspan="2"><input id="saveChanges" value="{$LNG.op_save_changes}" type="submit"></td>
		</tr>
		</tbody>
	</table>
	</form>
	{if $hiveNeedsUpgrade && $hiveCreateAvailable}
	<form id="hive-create-request" action="game.php?page=settings&amp;mode=requestHiveCreate" method="post"></form>
	{/if}
<script>
(function () {
	var banner = document.getElementById('userbanner-details');
	if (banner) {
		banner.addEventListener('toggle', function () {
			if (!banner.open) return;
			var img = document.getElementById('userpic');
			if (img && img.dataset.src && !img.getAttribute('src')) {
				img.setAttribute('src', img.dataset.src);
			}
		});
	}

	var referralInput = document.getElementById('referral-link');
	var copyBtn = document.getElementById('copy-referral-link');
	var copiedLabel = document.getElementById('referral-link-copied');
	if (referralInput && copyBtn) {
		copyBtn.addEventListener('click', function () {
			var value = referralInput.value;
			function showCopied() {
				if (!copiedLabel) return;
				copiedLabel.hidden = false;
				window.setTimeout(function () { copiedLabel.hidden = true; }, 1500);
			}
			function fallbackCopy() {
				referralInput.focus();
				referralInput.select();
				try {
					if (document.execCommand('copy')) {
						showCopied();
					}
				} catch (e) {}
			}
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(value).then(showCopied).catch(fallbackCopy);
			} else {
				fallbackCopy();
			}
		});
	}

	var tzDetails = document.getElementById('timezone-details');
	var tzSelect = document.getElementById('timezone-select');
	if (!tzDetails || !tzSelect) return;
	tzDetails.addEventListener('toggle', function () {
		if (!tzDetails.open || tzDetails.dataset.loaded === '1') return;
		tzDetails.dataset.loaded = '1';
		var selected = tzSelect.value;
		fetch('game.php?page=settings&mode=timezones&ajax=1', { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (groups) {
				tzSelect.innerHTML = '';
				var found = false;
				Object.keys(groups).forEach(function (continent) {
					var optgroup = document.createElement('optgroup');
					optgroup.label = continent;
					var cities = groups[continent];
					Object.keys(cities).forEach(function (value) {
						var opt = document.createElement('option');
						opt.value = value;
						opt.textContent = cities[value];
						if (value === selected) {
							opt.selected = true;
							found = true;
						}
						optgroup.appendChild(opt);
					});
					tzSelect.appendChild(optgroup);
				});
				// Keep the stored zone if it is missing from the continent list
				// (e.g. older values) so opening the picker does not silently
				// change the selection to the first America/* option.
				if (!found && selected) {
					var keep = document.createElement('option');
					keep.value = selected;
					keep.textContent = selected;
					keep.selected = true;
					tzSelect.insertBefore(keep, tzSelect.firstChild);
				}
			})
			.catch(function () {
				tzDetails.dataset.loaded = '0';
			});
	});
})();
</script>
{/block}
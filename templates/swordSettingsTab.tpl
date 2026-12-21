{**
 * templates/swordSettingsTab.tpl
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Deposit articles in remote repositories
 *}

<tab id="swordSettings" label="{translate key="plugins.generic.sword.settingsTabLabel"}">
	<div id="swordGridContainer"><div class="pkp_loading">
	<span class="pkp_spinner"></span>
	<span class="message">{translate key="common.loading"}</span>
	</div>
	 </div>
<script>
// Initialise JS handler.
	$(function() {ldelim}
		$('#swordGridContainer').pkpHandler(
			'$.pkp.controllers.UrlInDivHandler',
			{ldelim}
				sourceUrl: {$sourceUrl|json_encode},
				refreshOn: null
			{rdelim}
		);
	{rdelim});
</script>
</tab>

<label class="hamburger" for="toggle-menu" class="toggle-menu"><i class="fas fa-bars"></i></label>

<div class="planetImage no-mobile">
   {if $isPlayerCardActive}
   <a href="#" onclick="return Dialog.Playercard({$userID});"><img src="{$avatar}" width="50" height="50"></a>
   <div>{$LNG.tech.615}</div>
   <div><a href="#" onclick="return Dialog.Playercard({$userID});"><b>{$username}</b></a></div>
   <div><a href="game.php?page=universeSwitch" title="{$LNG.lm_universe_switch}">{$uni_name}</a></div>
   {else}
   <img src="{$avatar}" width="50" height="50">
   <div>{$LNG.tech.615}</div>
   <div><a href="game.php?page=settings"><b>{$username}</b></a></div>
   <div><a href="game.php?page=universeSwitch" title="{$LNG.lm_universe_switch}">{$uni_name}</a></div>
   {/if}
</div>

<div class="planetSelectorWrapper">
	<a href="game.php?page=overview">{include file="shared.planet-thumb.tpl" texture=$image dpath=$dpath width=50 height=50 alt=$LNG.lm_overview preferLite=true}</a>
	<div class="planetSelectorName" for="planetSelector"></div>
	<div class="no-mobile">&nbsp;</div>
	<div class="no-mobile">&nbsp;</div>
	<select id="planetSelector">
		{html_options options=$PlanetSelect selected=$current_pid}
	</select>
</div>

<div id="resources_mobile">
	{foreach $resourceTable as $resourceID => $resourceData}
	<div id="resource_mobile" class="resource-cell{if $resourceID == $smarty.const.RESOURCE_ENERGY} resource-cell--energy{elseif $resourceID == $smarty.const.RESOURCE_DARKMATTER} resource-cell--pizzabits{/if}" data-resource-id="{$resourceID}">
		<a href="#" onclick="return Dialog.info({$resourceID});">
			<span class="resource-cell__icon"><img src="{resource_image name=$resourceData.name}" alt=""></span>
			<div class="resource_name no-mobile">{$LNG.tech.$resourceID}</div>
			
			<div class="no-mobile">
				{if !isset($resourceData.current)}
					{* Energy: leftover / produced (EnergyBalanceService.available); red on deficit.
					   Leftover is produced − consumed. Negative first number means a true deficit
					   (e.g. −1,100 / 0), not the pre-#682 sign-flipped consumed mix. Tooltip = consumed. *}
					<div class="res_current tooltip" data-tooltip-content="{$resourceData.consumed|number_plain}">
						<span class="res_current_value{if $resourceData.inDeficit} is-energy-deficit{/if}">{$resourceData.available|number}</span>
						{if isset($resourceData.max)}&nbsp;/&nbsp;<span class="res_max">{$resourceData.max|number}</span>{/if}
					</div>
				{else}
					<div class="res_current{if isset($resourceData.max) && $resourceData.current >= $resourceData.max} is-over-capacity res_current_max{/if}" id="current_{$resourceData.name}" data-real="{$resourceData.current}">{$resourceData.current|number}</div>
				{/if}
				{if !isset($resourceData.current) || !isset($resourceData.max)}
					<div>&nbsp;</div>
				{else}
					<div class="res_max" id="max_{$resourceData.name}" data-real="{$resourceData.max}">{$resourceData.max|number}</div>
				{/if}
			</div>
			
			<div class="mobile">
				{if !isset($resourceData.current)}
					{* Leftover only; tooltip holds full leftover for shortly_number truncation *}
					<span class="res_current{if $resourceData.inDeficit} is-energy-deficit{/if}" data-tooltip-content="{$resourceData.available|number_plain}">{$resourceData.available|shortly_number}</span>
				{elseif !isset($resourceData.max)}
					<span class="res_current" id="current_{$resourceData.name}" data-real="{$resourceData.current}">{$resourceData.current|shortly_number}</span>
				{else}
					<span class="res_current{if $resourceData.current >= $resourceData.max} is-over-capacity res_current_max{/if}" id="current_{$resourceData.name}" data-real="{$resourceData.current}">{$resourceData.current|shortly_number}</span>
				{/if}
			</div>
		
			<!--
			<div class="mobile">
				{if !isset($resourceData.current)}
					{$resourceData.current = $resourceData.max + $resourceData.used}
						<td class="res_current tooltip mobile" data-tooltip-content="{$resourceData.current|number}">
							<span{if $resourceData.current < 0} style="color:red"{/if}>!{$resourceData.current|shortly_number}</span>
							<span{if $resourceData.current < 0} style="color:red"{/if} class="no-mobile">&nbsp;/&nbsp;@{$resourceData.max|number}</span>
						</td>
						<td class="res_current tooltip no-mobile" data-tooltip-content="{$resourceData.current|number}">
							<span{if $resourceData.current < 0} style="color:red"{/if}>!{$resourceData.current}</span>
							<span{if $resourceData.current < 0} style="color:red"{/if} class="no-mobile">&nbsp;/&nbsp;@{$resourceData.max|number}</span>
						</td>
				{else}
					<td class="res_current tooltip mobile" id="current_{$resourceData.name}" data-real="{$resourceData.current}" data-tooltip-content="{$resourceData.current|number}">#{$resourceData.current|shortly_number}</td>
					<td class="res_current no-mobile" id="current_{$resourceData.name}" data-real="{$resourceData.current}">#{$resourceData.current}</td>
				{/if}
				{if !isset($resourceData.current) || !isset($resourceData.max)}
				{else}
					<div class="res_max no-mobile" id="max_{$resourceData.name}" data-real="{$resourceData.current}">{$resourceData.max|number}</div>
				{/if}
			</div>
			-->
			
			<!--
			<div>
			{if true or $shortlyNumber}
				{if !isset($resourceData.current)}
				{$resourceData.current = $resourceData.max + $resourceData.used}
				<td class="res_current tooltip" data-tooltip-content="{$resourceData.current|number}"><span{if $resourceData.current < 0} style="color:red"{/if}>{$resourceData.current|shortly_number}</span></td>
				{else}
				<td class="res_current tooltip" id="current_{$resourceData.name}" data-real="{$resourceData.current}" data-tooltip-content="{$resourceData.current|number}">{$resourceData.current|shortly_number}</td>
				{/if}
			{else}
				{if !isset($resourceData.current)}
				{$resourceData.current = $resourceData.max + $resourceData.used}
				<div class="res_current"><span{if $resourceData.current < 0} style="color:red"{/if}>{$resourceData.current|number}&nbsp;/&nbsp;{$resourceData.max|number}</span></div>
				{else}
				<div class="res_current" id="current_{$resourceData.name}" data-real="{$resourceData.current}">{$resourceData.current|number}</div>
				{/if}
				{if !isset($resourceData.current) || !isset($resourceData.max)}
				<div>&nbsp;</div>
				{else}
				<div class="res_max" id="max_{$resourceData.name}" data-real="{$resourceData.current}">{$resourceData.max|number}</div>
				{/if}
			{/if}
			</div>
				-->
		</a>
	</div>
	{/foreach}
	
</div>

<!--
<table id="headerTable">
	<tbody>
		<tr>
			<td id="planetImage">
			   <img src="{$avatar}" width="50" height="50" alt="">
			   <div>{$LNG.tech.615} <b>{$username}</b></div>
			</td>
			<td id="planetSelectorWrapper">
			   {include file="shared.planet-thumb.tpl" texture=$image dpath=$dpath width=50 height=50 alt='' preferLite=true}
				<label for="planetSelector"></label>
				<select id="planetSelector">
					{html_options options=$PlanetSelect selected=$current_pid}
				</select>
			</td>
			<td id="resourceWrapper">
				<table id="resourceTable">
					<tbody>
						<tr>
							{foreach $resourceTable as $resourceID => $resourceData}
							<td>
								<a href="#" onclick="return Dialog.info({$resourceID});">
									<img src="{resource_image name=$resourceData.name}" alt="">
								</a>
							</td>
							{/foreach}
						</tr>
						<tr>
							{foreach $resourceTable as $resourceID => $resourceData}
							<td class="res_name">
								<a href="#" onclick="return Dialog.info({$resourceID});">
									<span style="color:red">
									{$LNG.tech.$resourceID}
									</span>
								</a>
							</td>
							{/foreach}
						</tr>
						{if $shortlyNumber}
						<tr>
							{foreach $resourceTable as $resourceID => $resourceData}
							{if !isset($resourceData.current)}
							{$resourceData.current = $resourceData.max + $resourceData.used}
							<td class="res_current tooltip" data-tooltip-content="{$resourceData.current|number}&nbsp;/&nbsp;{$resourceData.max|number}"><span{if $resourceData.current < 0} style="color:red"{/if}>{$resourceData.current|shortly_number}&nbsp;/&nbsp;{$resourceData.max|shortly_number}</span></td>
							{else}
							<td class="res_current tooltip" id="current_{$resourceData.name}" data-real="{$resourceData.current}" data-tooltip-content="{$resourceData.current|number}">{$resourceData.current|shortly_number}</td>
							{/if}
							{/foreach}
						</tr>
						<tr>
							{foreach $resourceTable as $resourceID => $resourceData}
							{if !isset($resourceData.current) || !isset($resourceData.max)}
							<td>&nbsp;</td>
							{else}
							<td class="res_max tooltip" id="max_{$resourceData.name}" data-real="{$resourceData.max}" data-tooltip-content="{$resourceData.max|number}">{$resourceData.max|shortly_number}</td>
							{/if}
							{/foreach}
						</tr>
						{else}
						<tr>
							{foreach $resourceTable as $resourceID => $resourceData}
							{if !isset($resourceData.current)}
							{$resourceData.current = $resourceData.max + $resourceData.used}
							<td class="res_current"><span{if $resourceData.current < 0} style="color:red"{/if}>{$resourceData.current|number}&nbsp;/&nbsp;{$resourceData.max|number}</span></td>
							{else}
							<td class="res_current" id="current_{$resourceData.name}" data-real="{$resourceData.current}">{$resourceData.current|number}</td>
							{/if}
							{/foreach}
						</tr>
						<tr>
							{foreach $resourceTable as $resourceID => $resourceData}
							{if !isset($resourceData.current) || !isset($resourceData.max)}
							<td>&nbsp;</td>
							{else}
							<td class="res_max" id="max_{$resourceData.name}" data-real="{$resourceData.current}">{$resourceData.max|number}</td>
							{/if}
							{/foreach}
						</tr>
						{/if}
					</tbody>
				</table>
			</td>
		</tr>
	</tbody>
</table>
-->
{if !$vmode}
<script src="scripts/game/topnav.js"></script>
<script type="text/javascript">
var viewShortlyNumber	= {$shortlyNumber|json};
var vacation			= {$vmode};
$(function() {
{foreach $resourceTable as $resourceID => $resourceData}
{if isset($resourceData.production)}
	resourceTicker({
		available: {$resourceData.current|json},
		limit: [0, {$resourceData.tickerLimit|json}],
		production: {$resourceData.production|json},
		valueElem: "current_{$resourceData.name}"
	}, true);
{/if}
{/foreach}
});
</script>
{if $hasGate}<script src="scripts/game/gate.js"></script>{/if}
{/if}
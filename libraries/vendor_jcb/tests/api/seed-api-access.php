<?php
/**
 * @package    Joomla.Component.Builder.Tests
 *
 * @created    25th November, 2026
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

$site = realpath($argv[1] ?? '');
if (PHP_SAPI !== 'cli' || getenv('JCB_DISPOSABLE_TEST') !== '1' || !$site
	|| !is_file($site . '/.jcb-api-test-site')
	|| trim(file_get_contents($site . '/.jcb-api-test-site')) !== $site)
{
	throw new RuntimeException('API access fixtures require the disposable compiler site.');
}

require $site . '/configuration.php';
$config = new JConfig();
if ($config->sitename !== 'JCB API tests' || !preg_match('/^\w+$/D', $config->dbprefix))
{
	throw new RuntimeException('Unexpected compiler site configuration.');
}

[$host, $port] = array_pad(explode(':', $config->host, 2), 2, 3306);
$db = new mysqli($host, $config->user, $config->password, $config->db, (int) $port);
$prefix = $config->dbprefix;
$demo = '1c20aec5-bf1a-44e7-9deb-d1c920ca591d';
$db->begin_transaction();

try
{
	$links = $db->query("SELECT id, addcustom_admin_views FROM `{$prefix}componentbuilder_component_custom_admin_views`
		WHERE joomla_component = '{$demo}' AND published = 1 FOR UPDATE")->fetch_assoc();
	if (!$links)
	{
		throw new RuntimeException('Demo is missing its Custom Admin links.');
	}
	$views = json_decode($links['addcustom_admin_views'], true, 512, JSON_THROW_ON_ERROR);
	$insert = $db->prepare("INSERT INTO `{$prefix}componentbuilder_custom_admin_view`
		(guid, name, system_name, codename, main_get, `default`, published, created)
		VALUES (?, ?, ?, ?, ?, '', 1, NOW())");

	foreach ([
		['1c236fab-67ee-45f4-b547-b24d70035e9e', 'qareport', 'bf0c72e1-f608-4d15-be16-572453fd0076'],
		['13cbf976-5234-47f2-a42e-38c57765dd72', 'qadetail', '9e74033f-f49e-486f-9879-779fa3bd2417'],
	] as [$guid, $code, $mainGet])
	{
		$insert->bind_param('sssss', $guid, $code, $code, $code, $mainGet);
		$insert->execute();
		$views[$code] = ['customadminview' => $guid, 'access' => '1', 'icomoon' => 'list'];
	}

	$json = json_encode($views, JSON_THROW_ON_ERROR);
	$update = $db->prepare("UPDATE `{$prefix}componentbuilder_component_custom_admin_views` SET addcustom_admin_views = ? WHERE id = ?");
	$update->bind_param('si', $json, $links['id']);
	$update->execute();

	// Allow the anonymous Looks list. Keep the Looking item private with its view ACL.
	$siteLinks = $db->query("SELECT id, addsite_views FROM `{$prefix}componentbuilder_component_site_views`
		WHERE joomla_component = '{$demo}' AND published = 1 FOR UPDATE")->fetch_assoc();
	$siteViews = json_decode($siteLinks['addsite_views'], true, 512, JSON_THROW_ON_ERROR);
	foreach ($siteViews as &$view)
	{
		if ($view['siteview'] === '6a2d74e5-5bc6-497e-a075-70f084174eec')
		{
			$view['access'] = '0';
			$view['public_access'] = '1';
		}
		elseif ($view['siteview'] === 'b302faa4-7476-4b1f-bcce-0b9b3f2a8be1')
		{
			$view['access'] = '1';
			$view['public_access'] = '0';
		}
	}
	unset($view);

	// Country stays administrator-only. An independently authored public Countries
	// view proves that selection does not depend on the site's plural view route.
	$publicGuid = '17ec47e5-cca2-4bcf-9a60-b6deddbabe57';
	$markup = base64_encode('<p id="public-countries-fixture">Public countries directory</p>');
	$insert = $db->prepare("INSERT INTO `{$prefix}componentbuilder_site_view`
		(guid, name, system_name, codename, main_get, `default`, published, created)
		VALUES (?, 'Countries', 'Public Countries', 'countries', 'bf0c72e1-f608-4d15-be16-572453fd0076', ?, 1, NOW())");
	$insert->bind_param('ss', $publicGuid, $markup);
	$insert->execute();
	$siteViews['countries'] = ['siteview' => $publicGuid, 'public_access' => '1', 'access' => '0'];
	$json = json_encode($siteViews, JSON_THROW_ON_ERROR);
	$update = $db->prepare("UPDATE `{$prefix}componentbuilder_component_site_views` SET addsite_views = ? WHERE id = ?");
	$update->bind_param('si', $json, $siteLinks['id']);
	$update->execute();

	// City can edit its selected State. State can only select its Country.
	$adminLinks = $db->query("SELECT id, addadmin_views FROM `{$prefix}componentbuilder_component_admin_views`
		WHERE joomla_component = '{$demo}' AND published = 1 FOR UPDATE")->fetch_assoc();
	$adminViews = json_decode($adminLinks['addadmin_views'], true, 512, JSON_THROW_ON_ERROR);
	foreach ($adminViews as &$view)
	{
		if (in_array($view['adminview'], ['3dbb581b-619a-4fb0-a6f6-e4a136ea31e2', '6c6345a1-e3e4-4840-8918-831034e95b19'], true))
		{
			$view['edit_create_site_view'] = '1';
		}
	}
	unset($view);
	$json = json_encode($adminViews, JSON_THROW_ON_ERROR);
	$update = $db->prepare("UPDATE `{$prefix}componentbuilder_component_admin_views` SET addadmin_views = ? WHERE id = ?");
	$update->bind_param('si', $json, $adminLinks['id']);
	$update->execute();

	// City uses the shared State picker without a Country field. Give Addresses its
	// own pickers so the row.country prerequisite applies only inside the subform.
	$pickers = [
		'country' => ['8d1b9d7e-77c1-43d9-bc97-0dd021bfe779', '43a60cda-23e3-49c6-b86d-203092f7f3d5'],
		'state' => ['1e666136-800a-486d-a8e8-13a054b7acde', 'a349764c-21c3-4007-8cf9-3eebe5bd1107'],
	];
	$source = $db->prepare("SELECT * FROM `{$prefix}componentbuilder_field` WHERE guid = ? AND published = 1");
	foreach ($pickers as $name => [$sourceGuid, $addressGuid])
	{
		$source->execute([$sourceGuid]);
		$field = $source->get_result()->fetch_assoc();
		if (!$field)
		{
			throw new RuntimeException("Demo is missing its {$name} picker.");
		}

		$xml = simplexml_load_string(json_decode($field['xml'], true, 512, JSON_THROW_ON_ERROR));
		if ($xml === false || (string) $xml['name'] !== $name || (string) $xml['type'] !== 'ModalSelect')
		{
			throw new RuntimeException("Unexpected Demo {$name} picker definition.");
		}
		$xml['unique_in_subform'] = 'true';
		if ($name === 'state')
		{
			$xml['cascade_filters'] = 'country=row.country';
			$xml['modal_filter_visibility'] = 'hide_preset';
		}

		unset($field['id']);
		$field['guid'] = $addressGuid;
		$field['asset_id'] = 0;
		$field['name'] = 'API Addresses ' . $field['name'];
		$element = dom_import_simplexml($xml);
		$field['xml'] = json_encode($element->ownerDocument->saveXML($element), JSON_THROW_ON_ERROR);
		$columns = array_keys($field);
		foreach ($columns as $column)
		{
			if (!preg_match('/^[A-Za-z0-9_]+$/D', $column))
			{
				throw new RuntimeException('Unexpected native field column name.');
			}
		}
		$insert = $db->prepare(
			"INSERT INTO `{$prefix}componentbuilder_field` (`" . implode('`, `', $columns) . '`)'
			. ' VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')'
		);
		$insert->execute(array_values($field));
	}

	$update = $db->prepare("UPDATE `{$prefix}componentbuilder_field` SET xml = REPLACE(REPLACE(xml,
		'1c8bc5a9-06ab-429f-99d7-0b48e6b2b118', ?),
		'e80df9fc-5f50-468d-888c-e19cd96c3db1', ?)
		WHERE guid = '71e5f1b0-7c81-4fbb-8a05-e3949212f2ed' AND published = 1
		AND xml LIKE '%1c8bc5a9-06ab-429f-99d7-0b48e6b2b118%'
		AND xml LIKE '%e80df9fc-5f50-468d-888c-e19cd96c3db1%'");
	$update->execute([$pickers['country'][1], $pickers['state'][1]]);
	if ($update->affected_rows !== 1)
	{
		throw new RuntimeException('Demo Addresses must contain both Country and State.');
	}
	$db->commit();
}
catch (Throwable $e)
{
	$db->rollback();
	throw $e;
}

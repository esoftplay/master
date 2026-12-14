<?php  if (!defined('_VALID_BBC')) exit('No direct script access allowed');

function user_device_config()
{
	global $Bbc;
	$Bbc->token_access  = '';
	$Bbc->token_refresh = '';
	if (!empty($_SERVER['HTTP_TOKEN_ACCESS']))
	{
		$Bbc->token_access  = _class('crypt')->decode(trim($_SERVER['HTTP_TOKEN_ACCESS']));
		$Bbc->token_refresh = trim($_SERVER['HTTP_TOKEN_REFRESH'] ?? '');
		return true;
	}
	return false;
}
/*
CARA PAKAI DI _setting.php
if($user_id = user_device_setting()) {
	.... di sini $user_id bisa dipakai ....
}
*/
function user_device_setting($mod_allow = 'token_refresh')
{
	global $Bbc, $db;
	$out = 0;
	if (!empty($Bbc->token_access))
	{
		$access = explode('-', $Bbc->token_access);
		if (!empty($access[0]) && !empty($access[1]))
		{
			list($id, $created) = $access;
			$data = $db->getRow("SELECT `id`, `user_id`, `refresh`, `expired`, `active`, `created` FROM `bbc_device` WHERE `id`=".intval($id));
			if (empty($data['id']))
			{
				$is_table = $db->getOne("SHOW TABLES LIKE 'bbc_device'");
				if (empty($is_table))
				{
					$q = "CREATE TABLE IF NOT EXISTS `bbc_device` (
						`id` bigint unsigned NOT NULL AUTO_INCREMENT,
						`user_id` int unsigned NOT NULL,
						`device_id` int unsigned DEFAULT NULL COMMENT 'untuk reference ke table lain jika ada',
						`refresh` varchar(255) DEFAULT '',
						`expired` datetime DEFAULT '0000-00-00 00:00:00',
						`active` tinyint unsigned NOT NULL DEFAULT '1',
						`created` datetime DEFAULT CURRENT_TIMESTAMP,
						PRIMARY KEY (`id`),
						KEY `device_id` (`device_id`),
						KEY `expired` (`expired`)
					) ENGINE=InnoDB DEFAULT CHARSET=utf8";
					if ($db->Execute($q))
					{
						return user_device_setting();
					}
				}else{
					output_json(['ok' => 0,'message' => lang('Sesi anda habis, silahkan login kembali.'), 'status_code' => 440]);
				}
			}else{
				if (
					// token_refresh tidak sama dengan yg di table
					(!empty($Bbc->token_refresh) && ($Bbc->token_refresh != $data['refresh']))
					// tanggal pembuatan token tidak sama
					|| (strtotime($data['created']) != $created)
					// tanggal pembuatan token tidak sama
					|| ((strtotime($data['expired']) <= strtotime('now')) && $Bbc->mod['task'] != $mod_allow)
				)
				{
					output_json(['ok' => 0,'message' => lang('Sesi anda habis, silahkan login kembali.'), 'status_code' => 440]);
				}else{
					$user_id = $db->cacheGetOne('SELECT `id` FROM `bbc_user` WHERE `id`='. intval($data['user_id']).' AND `active`=1');
					if (!empty($user_id))
					{
						$out = $user_id;
						if (get_once('user_device_setting', 1, 'day'))
						{
							$db->Execute("DELETE FROM `bbc_device` WHERE `expired` < DATE_SUB(NOW(), INTERVAL 1 MONTH) LIMIT 2000");
						}
					}
				}
			}
		}
	}
	return $out;
}

/* $device_id HANYA DIPAKAI UNTUK REFERENCE KE TABLE LAIN JIKA ADA */
function user_device_create($user_id, $device_id=0)
{
	global $db;
	$refresh  = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	$expired  = date('Y-m-d H:i:s', strtotime('+5 hours'));
	$created  = date('Y-m-d H:i:s');
	$token_id = $db->Insert('bbc_device', [
		'user_id'   => $user_id,
		'device_id' => $device_id,
		'refresh'   => $refresh,
		'expired'   => $expired,
		'created'   => $created
	]);
	return [
		'access'  => _class('crypt')->encode($token_id.'-'.strtotime($created)),
		'expired' => strtotime($expired),
		'refresh' => $refresh
	];
}

function user_device_update($device_id)
{
	global $db;
	$device_id = intval($device_id);
	$output    = [];
	if (!empty($device_id))
	{
		$data = $db->getRow("SELECT `id`, `user_id`, `device_id`, `expired` FROM `bbc_device` WHERE `id`={$device_id}");
		if (!empty($data['user_id']))
		{
			if (strtotime($data['expired'].' -5 minutes') <= time())
			{
				$output = user_device_create($data['user_id'], $data['device_id']);
				if (!empty($output['access']))
				{
					$db->Execute('DELETE FROM `bbc_device` WHERE `id`='.$device_id);
				}
			}
		}
	}
	return $output;
}

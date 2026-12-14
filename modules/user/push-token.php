<?php  if (!defined('_VALID_BBC')) exit('No direct script access allowed');

/*
UNTUK MEMPOSTING TOKEN PUSH DARI MOBILE APP (Method: POST)
ARGUMENTS:
$user_id   = [opsional]
$group_id  = [opsional] comma separated or Array
$username  = [opsional]
$token     = [wajib]
$push_id   = [optional] ID dari hasil return push-token sebelumnya untuk diupdate (biasanya krn update token krn tolen ada umurnya)
$old_id    = [optional] ID dari hasil return push-token sebelumnya untuk dihapus
$device    = [optional] nama atau jenis device yang digunakan untuk membuka app
*/
$output = array(
	'ok'      => 0,
	'message' => 'failed to save your data',
	'result'  => 0
	);

if (!empty($_POST['token']))
{
	$Bbc->allow_access = 0;
	if (empty($user_id))
	{
		$can_check = !empty($Bbc->token_access) || user_device_config();
		if ($can_check && ($user_id = user_device_setting()))
		{
			$Bbc->allow_access = 1;
		}
	} else {
		$user_id = intval($user_id);
		if (!empty($user_id))
		{
			$Bbc->allow_access = 1;
		}
	}

	if (!empty($user_id) && $Bbc->allow_access)
	{
		$token     = to_string($_POST['token'] ?? '');
		$user_id   = @intval($_POST['user_id']);
		$group_ids = to_string($_POST['group_id'] ?? '');
		$push_id   = @intval($_POST['push_id']);
		$username  = to_string($_POST['username'] ?? '');
		$device    = to_string($_POST['device'] ?? '');
		$os        = to_string($_POST['os']);
		_func('alert');
		$out = alert_push_signup($token, $user_id, $group_ids, $username, $device, $os, $push_id);
		if($out)
		{
			if (!empty($_POST['old_id']))
			{
				$old_id = intval($_POST['old_id']);
				$db->Execute("DELETE FROM `bbc_user_push` WHERE `id`={$old_id}");
			}
			$output = array(
				'ok'      => 1,
				'message' => 'success',
				'result'  => $out
				);
			// HAPUS TOKEN 1000 TOKEN LAMA YG GK KEPAKAI
			$path = sys_get_temp_dir().'/delete-token'.menu_save(_URL);
			$json = @json_decode(file_read($path), 1);
			$date = date('Y-m-d');
			if (empty($json[$date]))
			{
				$json = [$date => 1];
				file_write($path, json_encode($json));
				if (get_once('alert_fcm_verify', 1, 'day'))
				{
					alert_fcm_verify();
				}
			}
		}else{
			// $output['message'] = 'tidak ada output di "alert_push_signup":'.pr($out, 1);
		}
	}
}else{
	$output['result'] = [];
}
output_json($output);
/*
check database ada di /admin/index.php?mod=_cpanel.user&act=fcm-activate
di file: modules/_cpanel/admin/user/fcm-activate.php
*/
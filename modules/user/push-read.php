<?php  if (!defined('_VALID_BBC')) exit('No direct script access allowed');

/*
UNTUK MENANDAI BAHWA NOTIFIKASI TELAH BERHASIL DIBACA (Method: POST)
ARGUMENTS:
$notif_id  = [wajib] field ID dari table 'bbc_user_push_notif' || multiIDs sprti 2,3,5,6,12
*/

$output = array(
	'ok'      => 0,
	'message' => 'failed to save your data',
	'result'  => 0
	);
if (!empty($_POST['notif_id']))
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
		$ok       = false;
		$notif_id = to_string($_POST['notif_id']??'');
		if (is_numeric($notif_id))
		{
			$ok = $db->Update('bbc_user_push_notif', array('status' => 2), $notif_id);
		}else
		if (strpos($notif_id, ',') !== FALSE)
		{
			$ok = $db->Execute('UPDATE `bbc_user_push_notif` SET `status`=2 WHERE `id` IN ('.trim(preg_replace(['~[^0-9\,]+~s', '~\,{2,}~s'], ['', ','], $notif_id), ',').')');
		}
		if ($ok)
		{
			$output = array(
				'ok'      => 1,
				'message' => 'success',
				'result'  => $ok
				);
		}
	}
}
output_json($output);
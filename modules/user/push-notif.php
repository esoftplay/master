<?php  if (!defined('_VALID_BBC')) exit('No direct script access allowed');

/*
UNTUK MELIHAT DAFTAR NOTIFIKASI BERDASARKAN USER_ID MAUPUN GLOBAL (Method: POST)
ARGUMENTS: example -> /user/push-notif/DESC
$user_id   = [opsional]
$group_id  = [opsional]
$last_id   = [opsional] ID notifikasi yang paling terakhir diambil (Method: GET)
$id        = [opsional] menentukan ASC atau DESC untuk default nya ASC (Method: GET)
*/

$output = array(
	'ok'      => 0,
	'message' => 'no available notifications',
	'result'  => []
	);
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
	// $user_id   = @intval($_POST['user_id']);
	$group_id  = !empty($_POST['group_id']) ? explode(',', $_POST['group_id']) : [0]; // agar bisa multi group_id untuk list notif
	$group_id  = implode(',', array_filter(array_map('intval', $group_id)));
	$last_id   = @intval($_GET['last_id']);
	if (!empty($user_id))
	{
		$user_id  .= ',0';
	}
	if (!empty($group_id))
	{
		$group_id .= ',0';
	}
	$sql  = !empty($group_id) ? ' AND `group_id` IN ('.$group_id.')' : '';
	$sort = (!empty($_GET['id']) && strtoupper($_GET['id']) == 'DESC') ? 'DESC' : 'ASC';
	$sp   = ($sort == 'ASC') ? '>' : '<';
	if (!empty($last_id))
	{
		$add_sql = " AND `id` {$sp} {$last_id}";
	}else{
		$add_sql = '';
	}
	$data = $db->getAll("SELECT * FROM `bbc_user_push_notif` WHERE `user_id` IN ({$user_id}){$sql}{$add_sql} ORDER BY `id` {$sort} LIMIT 6");
	$next = '';
	if (!empty($data))
	{
		$dt = end($data);
		$is = $db->getOne("SELECT 1 FROM `bbc_user_push_notif` WHERE `user_id` IN ({$user_id}){$sql} AND `id` {$sp} {$dt['id']} LIMIT 1");
		if (!empty($is))
		{
			$next = _URL.'user/push-notif/'.$sort.'?last_id='.$dt['id'];
		}
	}
	$output = array(
		'ok'      => 1,
		'message' => 'success',
		'result'  => array(
			'list' => $data,
			'next' => $next
			)
		);
}

output_json($output);
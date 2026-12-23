<?php

/**
 * NGC-VOLUME-MANAGER v2.8.2 - Component
 *
 * © 2026 Abyss Morgan
 *
 * This component is free to use in both non-commercial and commercial projects.
 * No attribution required, but appreciated.
 */

declare(strict_types=1);

use App\VolumeManager;

error_reporting(E_ALL);

if(version_compare(PHP_VERSION, "{$php_version}.0", '<') || version_compare(PHP_VERSION, "{$php_version}.99", '>') || php_sapi_name() !== 'cli'){
	echo "Program must be run via PHP $php_version CLI";
	exit;
}

$has_errors = false;
$prefix = "php$php_version";
$extensions = get_loaded_extensions();
$required = [
	'mbstring',
	'readline',
	'curl',
	'sqlite3',
	'fileinfo',
	'intl',
];
foreach($required as $require){
	if(!in_array($require, $extensions)){
		echo "Program require $prefix-$require extension\r\n";
		$has_errors = true;
	}
}
if($has_errors) exit;

$includes = [
	'NGC/Core/Logs.php',
	'NGC/Core/Request.php',
	'NGC/Core/Core.php',
	'NGC/Core/IniFile.php',
	'NGC/Core/StopLoopException.php',
	'App/Tool.php',
	'App/Services/VolumeDictionary.php',
	'App/Services/VolumeIntegrity.php',
	'App/Services/VolumeService.php',
	'App/Tools/BackupCompact.php',
	'App/Tools/BackupEditConfig.php',
	'App/Tools/BackupGetList.php',
	'App/Tools/BackupMake.php',
	'App/Tools/BackupSendStatus.php',
	'App/Tools/BackupStatistic.php',
	'App/Tools/GeneralAbortOperation.php',
	'App/Tools/GeneralEditConfig.php',
	'App/Tools/GeneralGetOperationsList.php',
	'App/Tools/VolumeCheckDuplicates.php',
	'App/Tools/VolumeCleanupTrash.php',
	'App/Tools/VolumeDataCopy.php',
	'App/Tools/VolumeDataMove.php',
	'App/Tools/VolumeEditConfig.php',
	'App/Tools/VolumeGetList.php',
	'App/Tools/VolumeGetPath.php',
	'App/Tools/VolumeIdentify.php',
	'App/Tools/VolumeListFiles.php',
	'App/Tools/VolumeRegister.php',
	'App/Tools/VolumeSendStatus.php',
	'App/Tools/VolumeStatistic.php',
	'App/Tools/VolumeStatisticOffline.php',
	'App/Tools/VolumeUpdateMeta.php',
	'App/Tools/VolumeValidateFiles.php',
	'App/VolumeManager.php',
];

$debug = !isset($GLOBALS['NGC_BINARY']);

foreach($includes as $include){
	if(isset($GLOBALS['NGC_BINARY'])){
		eval($GLOBALS['NGC_BINARY']->get_php($include));
	} else {
		require_once __DIR__."/$include";
	}
}

$toolkit = new VolumeManager($argv, $debug, $php_version);
if(!$toolkit->abort){
	$toolkit->main();
}
?>
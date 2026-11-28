<?php

/**
 * NGC-VOLUME-MANAGER v2.8.0 - Component
 *
 * © 2026 Abyss Morgan
 *
 * This component is free to use in both non-commercial and commercial projects.
 * No attribution required, but appreciated.
 */

declare(strict_types=1);

namespace App\Services;

/**
 * Class VolumeDictionary
 * Provides dictionary for managing volumes.
 */
final class VolumeDictionary {

	/**
	 * Actions to take on corrupted files.
	 * @var array
	 */
	public static array $action_on_corrupted = [
		'report',
		'update',
		'trash',
	];

	/**
	 * Available fields for ordering volume data.
	 * @var array
	 */
	public static array $order_columns = [
		'id',
		'path',
		'checksum',
		'mime_type',
		'size',
		'modification_date',
		'validation_date',
	];

	/**
	 * Available order types (ascending/descending).
	 * @var array
	 */
	public static array $order_types = [
		'ASC',
		'DESC',
	];

	/**
	 * Available fields for encryption levels.
	 * @var array
	 */
	public static array $encryption_levels = [
		'None',
		'LEVEL 1',
		'LEVEL 2',
		'LEVEL 3',
	];

	/**
	 * Available fields for disk technologies.
	 * @var array
	 */
	public static array $disk_technologies = [
		'M.2',
		'SSD',
		'HDD',
		'FLASH',
	];

	/**
	 * Available fields for disk type.
	 * @var array
	 */
	public static array $disk_types = [
		'Internal',
		'External',
		'File',
	];

	/**
	 * Available http versions.
	 * @var array
	 */
	public static array $http_version = [
		CURL_HTTP_VERSION_1_0 => 'HTTP 1.0',
		CURL_HTTP_VERSION_1_1 => 'HTTP 1.1',
		CURL_HTTP_VERSION_2 => 'HTTP 2.0',
		// CURL_HTTP_VERSION_3 => 'HTTP 3.0',
	];

	/**
	 * Device hash algorithms (Names)
	 * @var array
	 */
	public static array $device_hash_names = [
		'sha3-224' => 'SHA3-224',
		'sha3-256' => 'SHA3-256',
		'sha3-384' => 'SHA3-384',
		'sha3-512' => 'SHA3-512',
		'sha224' => 'SHA224',
		'sha256' => 'SHA256',
		'sha384' => 'SHA384',
		'sha512' => 'SHA512',
		'sha512/224' => 'SHA512/224',
		'sha512/256' => 'SHA512/256',
		'whirlpool' => 'Whirlpool',
		'md5' => 'MD5',
	];

	/**
	 * Device hash algorithms (Length)
	 * @var array
	 */
	public static array $device_hash_length = [
		'sha3-224' => 28,
		'sha3-256' => 32,
		'sha3-384' => 48,
		'sha3-512' => 64,
		'sha224' => 28,
		'sha256' => 32,
		'sha384' => 48,
		'sha512' => 64,
		'sha512/224' => 28,
		'sha512/256' => 32,
		'whirlpool' => 64,
		'md5' => 16,
	];

	public const string HASH_ALGORITHM_COMPARE_DB = 'sha256';

	public const string HASH_ALGORITHM_VOLUME_ID = 'md5';

	public const string HASH_ALGORITHM_RELATIVE_KEY = 'md5';

	public const string HASH_ALGORITHM_DEFAULT = 'md5';

	public const int STATS_FILES_INCLUDED = 0;

	public const int STATS_FILES_EXCLUDED = 1;

	public const int STATS_FILES_UNCHANGED = 2;

	public const int STATS_INVALID_PATH = 3;

	public const int STATS_UNABLE_TO_COPY = 10;

	public const int STATS_UNABLE_TO_ALLOCATE = 11;

	public const int STATS_UNABLE_TO_TRASH = 12;

	public const int STATS_FILES_UNIQUE = 13;

	public const int STATS_FILES_DUPLICATE = 14;

	public const int STATS_CHECKSUM_GENERATED = 100;

	public const int STATS_CHECKSUM_UPDATED = 101;

	public const int STATS_VALIDATION_SUCCESS = 200;

	public const int STATS_VALIDATION_FAILED = 201;

	public const int STATS_FILES_MOVE_SUCCESS = 300;

	public const int STATS_FILES_MOVE_FAILED = 301;

	public const int STATS_FILES_COPY_SUCCESS = 400;

	public const int STATS_FILES_COPY_FAILED = 401;

	public const int STATS_FILES_TRASH_SUCCESS = 500;

	public const int STATS_FILES_TRASH_FAILED = 501;

	public const int STATS_FILES_DELETE_SUCCESS = 600;

	public const int STATS_FILES_DELETE_FAILED = 601;

}
?>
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

namespace App;

/**
 * Class Tool
 */
class Tool {

	/**
	 * Get CLI tool data.
	 * @return object
	 */
	public static function get_cli() : object {
		return (object)[
			'command' => static::TOOL_CLI,
			'params' => [
				'name' => static::TOOL_NAME,
				'class' => static::class,
				'arguments' => static::TOOL_ARGUMENTS,
			],
		];
	}

}
?>
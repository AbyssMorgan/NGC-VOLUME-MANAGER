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

namespace App\Tools;

use Throwable;
use App\Tool;
use App\VolumeManager;
use NGC\Core\StopLoopException;
use App\Services\VolumeIntegrity as VI;

/**
 * Class VolumeListFiles
 * Writes lists of included, excluded and invalid files on a volume.
 */
final class VolumeListFiles extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Volume list files';

	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--volume-list-files';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<volume_id> <output_file> [--include] [--exclude] [--invalid]';

	/**
	 * The core VolumeManager instance.
	 * @var VolumeManager
	 */
	private VolumeManager $core;

	/**
	 * Constructor.
	 * @param VolumeManager $core The core VolumeManager instance.
	 */
	public function __construct(VolumeManager $core){
		$this->core = $core;
	}

	/**
	 * Handles CLI mode for listing volume files.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		if(!isset($this->core->arguments[0]) || !isset($this->core->arguments[1])){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}

		$volume_id = $this->core->arguments[0];
		$disk = $this->core->manager->get_path_by_volume_id($volume_id);
		if(\is_null($disk)){
			$this->core->echo("Volume \"$volume_id\" not found");
			return false;
		}

		$output_file = $this->core->get_path($this->core->arguments[1]);
		$run_options = (object)[
			'list_include' => false,
			'list_exclude' => false,
			'list_invalid' => false,
		];

		$args = $this->core->arguments;
		for($i = 2; $i < \count($args); $i++){
			switch($args[$i]){
				case '--include':{
					$run_options->list_include = true;
					break;
				}
				case '--exclude': {
					$run_options->list_exclude = true;
					break;
				}
				case '--invalid': {
					$run_options->list_invalid = true;
					break;
				}
			}
		}

		if(!$run_options->list_include && !$run_options->list_exclude && !$run_options->list_invalid){
			$this->core->echo("At least one action parameter is required: --include, --exclude, --invalid");
			return false;
		}

		$output_directory = \pathinfo($output_file, PATHINFO_DIRNAME);
		if(!\file_exists($output_directory) && !$this->core->mkdir($output_directory)){
			$this->core->echo("Failed create output directory \"$output_directory\"");
			return false;
		}
		if(\file_exists($output_file) && \is_dir($output_file)){
			$this->core->echo("Invalid output file \"$output_file\"");
			return false;
		}

		return $this->execute($disk, $output_file, $run_options);
	}

	/**
	 * Handles interactive mode for listing volume files.
	 * @return bool True if successful, false otherwise.
	 */
	public function interactive() : bool {
		while(true){
			$disk = $this->core->manager->select_volume("Volume: ", false, true);
			if($disk === false) return false;

			$output_file = null;
			while(true){
				$output_file = $this->core->get_input_file("Output file: ", false, true);
				if($output_file === false) return false;
				if(\file_exists($output_file) && \is_dir($output_file)){
					$this->core->echo("Invalid output file");
					continue;
				}
				if(\file_exists($output_file) && !$this->core->get_confirm("Overwrite existing output file (Y/N): ")){
					continue;
				}
				break;
			}

			while(true){
				$run_options = (object)[
					'list_include' => $this->core->get_confirm("List included files (Y/N): "),
					'list_exclude' => $this->core->get_confirm("List excluded files (Y/N): "),
					'list_invalid' => $this->core->get_confirm("List invalid files (Y/N): "),
				];
				if($run_options->list_include || $run_options->list_exclude || $run_options->list_invalid) break;
				$this->core->echo("At least one file list must be selected");
			}

			$this->execute($disk, $output_file, $run_options);
			$this->core->clear(true);
			$this->core->init_logs();
		}
	}

	/**
	 * Executes the volume file listing operation.
	 * @param string $disk The volume path.
	 * @param string $output_file The destination output file.
	 * @param object $run_options The selected output categories.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute(string $disk, string $output_file, object $run_options) : bool {
		if(!\file_exists($disk)){
			$this->core->echo("Volume path \"$disk\" not exists");
			return false;
		}

		$database = $this->core->get_path("$disk/{$this->core->manager->path_volume_db}");
		$volume_config = $this->core->manager->get_volume_config($disk);
		if($volume_config === false){
			$this->core->manager->log_error("Invalid volume config", $this->core->interactive);
			return false;
		}
		if(!\file_exists($database)){
			$this->core->manager->log_error("Volume database \"$database\" not exists", $this->core->interactive);
			return false;
		}

		$folders = $this->core->manager->get_folders($disk);
		if($folders === false) return false;

		$volume_name = $volume_config->get('group_name')." > ".$volume_config->get('name');

		$this->core->write_log("CREATE \"{$this->core->manager->file_process}\"");
		\file_put_contents($this->core->manager->file_process, self::TOOL_NAME.";$volume_name");

		$output_handler = @\fopen($output_file, 'wb');
		if(!$output_handler){
			$this->core->manager->log_error("Failed open output file \"$output_file\"", $this->core->interactive);
			$this->close_locks();
			return false;
		}
		\fwrite($output_handler, "Action;File size;Path".PHP_EOL);

		$integrity = new VI($database, $disk, $this->core->get_system_type());

		$options = (object)[
			'pattern_include' => $this->core->manager->get_filters($disk, 'include'),
			'pattern_exclude' => $this->core->manager->get_filters($disk, 'exclude'),
			'windows_path_restriction' => $integrity->get_windows_path_restriction(),
		];
		
		$integrity->disconnect();
		unset($integrity);

		$output_file_normalized = $this->core->get_path($output_file);
		try {
			$this->core->process_files($folders, function(string $file) use (&$options, &$run_options, &$output_handler, &$output_file_normalized) : void {
				if(\file_exists($this->core->manager->file_abort)){
					throw new StopLoopException();
				}
				if($this->core->same_path($file, $output_file_normalized)) return;

				$size = \filesize($file);
				$excluded = false;
				if(!empty($options->pattern_include) && !$this->core->matches_path_wildcard_filters($file, $options->pattern_include)){
					$excluded = true;
				}
				if(!$excluded && !empty($options->pattern_exclude) && $this->core->matches_path_wildcard_filters($file, $options->pattern_exclude)){
					$excluded = true;
				}

				if($excluded){
					if($run_options->list_exclude){
						$this->write_output_row($output_handler, 'EXCLUDE', $size, $file);
					}
					return;
				}

				if($options->windows_path_restriction && !$this->core->is_windows_safe_path($file)){
					if($run_options->list_invalid){
						$this->write_output_row($output_handler, 'INVALID', $size, $file);
					}
					return;
				}

				if($run_options->list_include){
					$this->write_output_row($output_handler, 'INCLUDE', $size, $file);
				}
			});
		}
		catch(StopLoopException $e){
			$this->core->echo("Operation aborted");
		}

		\fflush($output_handler);
		\fclose($output_handler);

		$this->close_locks();

		$this->core->echo("File list written to \"$output_file\"");

		if($this->core->interactive){
			$this->core->interactive_open_logs();
			$this->core->pause("Operation done, press any key to back to select volume");
		} else {
			$this->core->echo("Operation done");
		}
		return true;
	}

	/**
	 * Writes one semicolon-separated output row.
	 * @param resource $handler Output file handler.
	 * @param string $action Action name.
	 * @param int $size File size.
	 * @param string $path File path.
	 * @return void
	 */
	private function write_output_row($handler, string $action, int $size, string $path) : void {
		$path = \str_replace('"', '""', $path);
		\fwrite($handler, $action.";".$size.";\"".$path."\"".PHP_EOL);
	}

	/**
	 * Closes file locks.
	 * @return void
	 */
	public function close_locks() : void {
		$this->core->delete($this->core->manager->file_process);
		$this->core->delete($this->core->manager->file_abort);
		$this->core->manager->memory_clean();
	}

	/**
	 * Exception handler callback.
	 * @param Throwable $e Exception data.
	 * @return void
	 */
	public function exception_handler(Throwable $e) : void {
		$this->core->manager->exception_handler($e);
		$this->close_locks();
	}
}
?>

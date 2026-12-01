<?php

/**
 * NGC-VOLUME-MANAGER v2.8.1 - Component
 *
 * © 2026 Abyss Morgan
 *
 * This component is free to use in both non-commercial and commercial projects.
 * No attribution required, but appreciated.
 */

declare(strict_types=1);

namespace App\Tools;

use Exception;
use App\Tool;
use App\VolumeManager;

/**
 * Class GeneralAbortOperation
 * Handles aborting operations in the NGC Volume Manager.
 */
final class GeneralAbortOperation extends Tool {

	/**
	 * Tool name.
	 * @var string
	 */
	public const string TOOL_NAME = 'Abort operation';

	/**
	 * Tool CLI command.
	 * @var string
	 */
	public const string TOOL_CLI = '--abort-operation';

	/**
	 * Tool CLI arguments.
	 * @var string
	 */
	public const string TOOL_ARGUMENTS = '<operation_type|all> <operation_name|all> [--json]';

	/**
	 * The core script instance.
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
	 * Handles CLI mode for aborting operations.
	 * @return bool True if successful, false otherwise.
	 */
	public function cli() : bool {
		if(!isset($this->core->arguments[0]) && !isset($this->core->arguments[1])){
			$this->core->echo("Usage: ".self::TOOL_CLI." ".self::TOOL_ARGUMENTS);
			return false;
		}
		$search_operation_type = \strtolower($this->core->arguments[0] ?? '');
		$search_operation_name = \strtolower($this->core->arguments[1] ?? '');
		$process_ids = [];
		$tasks = $this->core->get_files($this->core->manager->folder_process, ['operation']);
		foreach($tasks as $task){
			[$operation_type, $operation_name] = \explode(";", \strtolower(\file_get_contents($task)), 2);
			if(($operation_type == $search_operation_type || $search_operation_type == 'all') && ($operation_name == $search_operation_name || $search_operation_name == 'all')){
				$process_ids[] = \pathinfo($task, PATHINFO_FILENAME);
				break;
			}
		}
		return $this->execute($process_ids);
	}

	/**
	 * Handles interactive mode for selecting and aborting operations.
	 * @return false Always false.
	 */
	public function interactive() : false {
		while(true){
			$data_table = [];
			$options = [];
			$id = 0;

			$data_table[] = ["-1", "- All operations"];

			$tasks = $this->core->get_files($this->core->manager->folder_process, ['operation']);
			foreach($tasks as $task){
				$process_id = \pathinfo($task, PATHINFO_FILENAME);
				if(\file_exists($this->core->get_path("{$this->core->manager->folder_abort}/$process_id"))) continue 1;
				$fp = @\fopen($task, 'r');
				if($fp === false) continue 1;
				if(\flock($fp, LOCK_EX | LOCK_NB)){
					\fclose($fp);
					$this->core->delete($task);
					continue 1;
				}
				$content = \fgets($fp);
				\fclose($fp);
				[$operation_type, $operation_name] = \explode(";", $content, 2);
				$data_table[] = [$id, "- $operation_name", "[$operation_type]"];
				$options[$id] = $process_id;
				$id++;
			}
			unset($tasks, $task, $process_id, $content, $operation_type, $operation_name, $fp);

			$this->core->echo("Tasks:");
			$this->core->print_data_table($this->core->get_data_table($data_table));
			$this->core->echo();

			while(true){
				$action = $this->core->get_input("Task: ");
				if($action == '#') return false;
				if(!isset($options[$action]) && $action != '-1') continue 1;
				$this->core->clear(true);
				break 1;
			}

			if($action == '-1'){
				$this->execute($options);
			} else {
				$this->execute([$options[$action]]);
			}
			
			$this->core->clear(true);
			$this->core->init_logs();
		}
	}

	/**
	 * Executes the abort operation.
	 * @param array $process_ids The process ID to abort.
	 * @return bool True if successful, false otherwise.
	 */
	public function execute(array $process_ids) : bool {
		$errors = [];
		foreach($process_ids as $process_id){
			$file_abort = $this->core->get_path("{$this->core->manager->folder_abort}/$process_id");
			if(\file_exists($file_abort)) continue;
			try {
				\file_put_contents($file_abort, "ABORT");
			}
			catch(Exception $e){
				if($this->core->json){
					$errors[] = "Failed create \"$file_abort\" ".$e->getMessage();
				} else {
					$this->core->echo("Failed create \"$file_abort\" ".$e->getMessage());
				}
				continue;
			}
		}
		if($this->core->interactive){
			$this->core->pause("Operation done, press any key to back to select task");
		} elseif($this->core->json){
			$this->core->json(['errors' => true, 'messages' => \implode("\r\n", $errors)]);
		} else {
			$this->core->echo("Operation done");
		}
		unset($file_abort);
		return true;
	}

}
?>
<?php

use WP_CLI\Utils;
use WP_CLI\Path;

class EvalFile_Command extends WP_CLI_Command {

	/**
	 * Loads and executes a PHP file.
	 *
	 * Note: because code is executed within a method, global variables need
	 * to be explicitly globalized.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The path to the PHP file to execute.  Use '-' to run code from STDIN.
	 *
	 * [<arg>...]
	 * : One or more positional arguments to pass to the file. They are placed in the $args variable.
	 *
	 * [--skip-wordpress]
	 * : Load and execute file without loading WordPress.
	 *
	 * [--use-include]
	 * : Process the provided file via include instead of evaluating its contents.
	 *
	 * [--hook=<hook>]
	 * : Execute file after a specific WordPress hook has fired.
	 *
	 * @when before_wp_load
	 *
	 * ## EXAMPLES
	 *
	 *     # Execute file my-code.php and pass value1 and value2 arguments.
	 *     # Access arguments in $args array ($args[0] = value1, $args[1] = value2).
	 *     $ wp eval-file my-code.php value1 value2
	 *
	 *     # Execute file after the 'init' hook.
	 *     $ wp eval-file my-code.php --hook=init
	 *
	 * @param non-empty-list<string>                                              $args       Positional arguments.
	 * @param array{'skip-wordpress'?: bool, 'use-include'?: bool, hook?: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		$file = array_shift( $args );

		if ( '-' !== $file && ! file_exists( $file ) ) {
			WP_CLI::error( "'$file' does not exist." );
		}

		$use_include = Utils\get_flag_value( $assoc_args, 'use-include', false );

		if ( '-' === $file && $use_include ) {
				WP_CLI::error( '"-" and "--use-include" parameters cannot be used at the same time' );
		}

		$execute_closure = function () use ( $file, $args, $use_include ) {
			self::execute_eval( $file, $args, $use_include );
		};

		$hook           = Utils\get_flag_value( $assoc_args, 'hook' );
		$skip_wordpress = Utils\get_flag_value( $assoc_args, 'skip-wordpress' );

		if ( $hook && null !== $skip_wordpress ) {
			WP_CLI::error( 'The --hook parameter cannot be used with --skip-wordpress.' );
		}

		if ( $hook ) {
			WP_CLI::add_wp_hook( $hook, $execute_closure );
		}

		if ( null === $skip_wordpress ) {
			WP_CLI::get_runner()->load_wordpress();
		}

		if ( ! $hook ) {
			$execute_closure();
		}
	}

	/**
	 * Evaluate a provided file.
	 *
	 * @param string $file Filepath to execute, or - for STDIN.
	 * @param mixed  $positional_args Array of positional arguments to pass to the file.
	 * @param bool $use_include Process the provided file via include instead of evaluating its contents.
	 */
	private static function execute_eval( $file, $positional_args, $use_include ) {
		global $args;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$args = $positional_args;
		unset( $positional_args );

		if ( '-' === $file ) {
			eval( '?>' . file_get_contents( 'php://stdin' ) );
		} elseif ( $use_include ) {
			include $file;
		} else {
			$file_contents = file_get_contents( $file );

			if ( false === $file_contents ) {
				WP_CLI::error( "Could not read '$file'." );
			}

			// Adjust for __FILE__ and __DIR__ magic constants.
			try {
				$file_contents = Path::replace_path_consts( $file_contents, $file );
			} catch ( RuntimeException $e ) {
				WP_CLI::error( "Could not prepare '$file' for evaluation: " . $e->getMessage() );
			}

			// Remove a shebang line, but keep the line break so line numbers stay intact.
			if ( 0 === strncmp( $file_contents, '#!', 2 ) ) {
				$line_break    = strpos( $file_contents, "\n" );
				$file_contents = false === $line_break ? '' : substr( $file_contents, $line_break );
			}

			eval( '?>' . $file_contents );
		}
	}
}

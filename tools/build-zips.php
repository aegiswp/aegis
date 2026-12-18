<?php
/**
 * Builds the two installable theme packages.
 *
 * - aegis.zip: the GitHub package, with the updater and the companion installer.
 * - aegis-org.zip: the WordPress.org package, without either.
 *
 * Both follow .distignore and have a single `aegis/` root folder.
 *
 * Usage: php tools/build-zips.php [output-folder]   (default: dist/)
 *
 * @package Aegis
 * @since   1.2.0
 */

declare( strict_types=1 );

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$aegis_root = str_replace( '\\', '/', dirname( __DIR__ ) );
$aegis_out  = $argv[1] ?? $aegis_root . '/dist';

/** Classes that only the GitHub package ships. */
$aegis_github_only = array( 'GitHubUpdater', 'CompanionGitHubInstaller' );

/**
 * Turns one .distignore line into a regular expression, following rsync's rules.
 *
 * @since 1.2.0
 *
 * @param string $rule Exclude rule.
 *
 * @return string
 */
function aegis_exclude_regex( string $rule ): string {
	$anchored = str_starts_with( $rule, '/' );
	$dir_only = str_ends_with( $rule, '/' );
	$regex    = strtr(
		preg_quote( trim( $rule, '/' ), '#' ),
		array(
			'\*\*' => '.*',
			'\*'   => '[^/]*',
			'\?'   => '[^/]',
		)
	);

	return '#' . ( $anchored ? '^' : '(^|/)' ) . $regex . ( $dir_only ? '/' : '(/|$)' ) . '#';
}

/**
 * Lists the files a package contains, relative to the theme root.
 *
 * Dot files and folders are never packaged.
 *
 * @since 1.2.0
 *
 * @param string   $root  Theme root.
 * @param string[] $rules Exclude regular expressions.
 *
 * @return string[]
 */
function aegis_package_files( string $root, array $rules ): array {
	$excluded = static function ( string $path ) use ( $rules ): bool {
		foreach ( $rules as $rule ) {
			if ( preg_match( $rule, $path ) ) {
				return true;
			}
		}
		return false;
	};

	$filter = new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		static function ( SplFileInfo $file ) use ( $root, $excluded ): bool {
			$path = substr( str_replace( '\\', '/', $file->getPathname() ), strlen( $root ) + 1 );

			return ! str_starts_with( $file->getFilename(), '.' ) && ! $excluded( $file->isDir() ? $path . '/' : $path );
		}
	);

	$files = array();
	foreach ( new RecursiveIteratorIterator( $filter ) as $file ) {
		$files[] = substr( str_replace( '\\', '/', $file->getPathname() ), strlen( $root ) + 1 );
	}

	sort( $files );

	return $files;
}

$aegis_rules = array();
foreach ( file( $aegis_root . '/.distignore', FILE_IGNORE_NEW_LINES ) as $aegis_line ) {
	$aegis_line = trim( $aegis_line );
	if ( '' !== $aegis_line && ! str_starts_with( $aegis_line, '#' ) ) {
		$aegis_rules[] = aegis_exclude_regex( $aegis_line );
	}
}

$aegis_files = aegis_package_files( $aegis_root, $aegis_rules );

foreach ( $aegis_files as $aegis_file ) {
	if ( str_starts_with( $aegis_file, 'vendor/composer/autoload_' )
		&& preg_match( '#phpunit/phpunit|myclabs/deep-copy#', (string) file_get_contents( $aegis_root . '/' . $aegis_file ) ) ) {
		fwrite( STDERR, "The Composer autoloader lists development packages. Run `composer install --no-dev` first.\n" );
		exit( 1 );
	}
}

if ( ! is_dir( $aegis_out ) && ! mkdir( $aegis_out, 0755, true ) ) {
	fwrite( STDERR, "Cannot create {$aegis_out}.\n" );
	exit( 1 );
}

foreach ( array( 'aegis.zip' => false, 'aegis-org.zip' => true ) as $aegis_name => $aegis_for_org ) {
	$aegis_zip  = new ZipArchive();
	$aegis_path = $aegis_out . '/' . $aegis_name;

	if ( true !== $aegis_zip->open( $aegis_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
		fwrite( STDERR, "Cannot write {$aegis_path}.\n" );
		exit( 1 );
	}

	$aegis_count = 0;

	foreach ( $aegis_files as $aegis_file ) {
		if ( $aegis_for_org && preg_match( '#^src/Admin/(' . implode( '|', $aegis_github_only ) . ')\.php$#', $aegis_file ) ) {
			continue;
		}

		$aegis_content = (string) file_get_contents( $aegis_root . '/' . $aegis_file );

		if ( $aegis_for_org && 'style.css' === $aegis_file ) {
			$aegis_content = (string) preg_replace( '/^[ \t*]*Update URI:.*\R/m', '', $aegis_content );
		}

		// A classmap entry for a missing file raises a warning when the class is looked up.
		if ( $aegis_for_org && str_starts_with( $aegis_file, 'vendor/composer/autoload_' ) ) {
			$aegis_content = (string) preg_replace( '/^.*(' . implode( '|', $aegis_github_only ) . ')\.php.*\R/m', '', $aegis_content );
		}

		$aegis_zip->addFromString( 'aegis/' . $aegis_file, $aegis_content );
		++$aegis_count;
	}

	$aegis_zip->close();

	printf( "%s: %d files, %.1f MB\n", $aegis_name, $aegis_count, filesize( $aegis_path ) / 1048576 );
}

<?php

// Reads the code of the plugins and themes which are on the site, to know which names of the
// database they use. It never runs that code, it only looks for the names in it.
//
// A list of plugins can be wrong or late, the code on the server can't: a name which is in there is
// used (or at least read) by something which is still here, so it must never be called a leftover.
// The work is cut in steps, and its result is one option: name => [ folder => score ].
class Meow_DBCLNR_Code
{
	const OPTION = 'dbclnr_code_index';
	const TRIES = 'dbclnr_code_tries';
	const VERSION = 2;

	// Cleaners know the names of everybody, that doesn't make them the owners.
	static private $ignored = [ 'database-cleaner', 'database-cleaner-pro', 'advanced-database-cleaner', 'wp-optimize', 'plugins-garbage-collector', 'wp-sweep' ];

	const CALLS = '/(?:_option|_site_option|register_setting|register_post_type|_schedule_event|_single_event|_next_scheduled|_post_meta|_user_meta|_term_meta|_metadata)\s*\([^\'"\n]{0,40}[\'"]';

	// 'user_' . $id: this says nothing about who owns it.
	static private $generic = '/^_?(widget|theme|theme_mods|transient|transient_timeout|site_transient|post|page|user|meta|option|options|field|admin|plugin|plugins|theme|schema|license|closedpostboxes|metaboxhidden|meta-box-order|screen_layout|edit|manage|update|delete|default|custom|table|wp|http|https|data|action|filter|taxonomy|category|index|search|settings|section|button)[_\-.]$/';

	private $folders = null;
	private $found = null;
	private $certain = null;

	// [ key => [ 'path' =>, 'version' => ] ]. $folders comes from Owners::installed().
	public function __construct( $folders ) {
		$this->folders = array_diff_key( $folders, array_flip( self::$ignored ) );
	}

	private function load() {
		$this->forget_huge();
		$index = get_option( self::OPTION );
		// The first version is the same, without the names which stand for many.
		if ( is_array( $index ) && ( $index['version'] ?? 0 ) === 1 ) { $index['version'] = self::VERSION; }
		if ( !is_array( $index ) || ( $index['version'] ?? 0 ) !== self::VERSION ) {
			$index = [ 'version' => self::VERSION, 'found' => [], 'looked' => [], 'now' => [], 'done' => [], 'round' => [], 'file' => 0 ];
		}
		return $index;
	}

	// Before the names were folded, this could weigh 13 MB, and seven times more once loaded: loading it
	// is already too much for some servers.
	private function forget_huge() {
		global $wpdb;
		static $is_checked = false;
		if ( $is_checked ) { return; }
		$is_checked = true;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT LENGTH(option_value) AS bytes, LEFT(option_value, 40) AS start FROM $wpdb->options WHERE option_name = %s", self::OPTION ) );
		if ( $row && $row->bytes > 3 * MB_IN_BYTES && strpos( $row->start, '"version";i:1;' ) ) {
			delete_option( self::OPTION );
			delete_option( self::TRIES );
		}
	}

	private function signature( $folder ) {
		return $folder['version'] . '|' . (int)@filemtime( $folder['path'] );
	}

	// What is known already: name => [ folder => score ], only for folders which are still there.
	public function found() {
		if ( $this->found !== null ) { return $this->found; }
		$found = [];
		foreach ( $this->load()['found'] as $name => $scores ) {
			$scores = array_intersect_key( $scores, $this->folders );
			if ( $scores ) { $found[$name] = $scores; }
		}
		return $this->found = $found;
	}

	// The folders with this name in their code. The tabs ask for real names, and many of them can be
	// one here (see Meow_DBCLNR_Names).
	public function readers( $name ) {
		$found = $this->found();
		return $found[$name] ?? $found[ Meow_DBCLNR_Names::fold( $name ) ] ?? [];
	}

	public function is_certain( $name ) {
		$this->certain = $this->certain ?? array_flip( $this->certain() );
		return isset( $this->certain[$name] ) || isset( $this->certain[ Meow_DBCLNR_Names::fold( $name ) ] );
	}

	// Until a folder is read, any name could be in it, so 'finished' is false after an update too.
	public function progress( $names ) {
		$index = $this->load();
		$left = $this->left( $index, $names );
		$total = count( $this->folders );
		return [ 'total' => $total, 'done' => $total - count( $left ), 'finished' => !$left ];
	}

	// The names whose answer is certain: they were looked for in everything which is here.
	public function certain() {
		$index = $this->load();
		foreach ( $this->folders as $key => $folder ) {
			if ( ( $index['done'][$key] ?? '' ) !== $this->signature( $folder ) ) { return []; }
		}
		return $index['looked'];
	}

	// The folders to read: new or updated ones, and all of them when there are new names.
	private function left( $index, $names ) {
		$new = array_diff( $names, $index['looked'] );
		$again = $new && array_diff( $new, $index['now'] );
		return array_values( array_filter( array_keys( $this->folders ), function ( $key ) use ( $index, $new, $again ) {
			return ( $index['done'][$key] ?? '' ) !== $this->signature( $this->folders[$key] ) || $new && ( $again || !isset( $index['round'][$key] ) );
		} ) );
	}

	// $names: every name of the database, tables without their prefix.
	public function step( $names, $seconds = 3 ) {
		$index = $this->load();
		// A step which never ended (time or memory limit) is started again one file at a time, and the
		// file it always dies on is left out: one odd file must not block the whole screen.
		$tries = (int)get_option( self::TRIES, 0 );
		$until = microtime( true ) + ( $tries ? 0 : $seconds );
		$is_skipping = $tries > 2;
		update_option( self::TRIES, $tries + 1, false );
		$index['looked'] = array_values( array_intersect( $index['looked'], $names ) );
		$new = array_values( array_diff( $names, $index['looked'] ) );
		if ( array_diff( $new, $index['now'] ) ) {
			$index['round'] = [];
			$index['file'] = 0;
		}
		$index['now'] = $new;
		$has_read = false;
		foreach ( $this->left( $index, $names ) as $key ) {
			$is_updated = ( $index['done'][$key] ?? '' ) !== $this->signature( $this->folders[$key] );
			$wanted = array_fill_keys( $is_updated ? $names : $new, true );
			$starts = $this->starts( array_keys( $wanted ) );
			// Forget what an older version of the plugin used.
			if ( !$index['file'] && $is_updated ) {
				foreach ( $index['found'] as $name => $scores ) { unset( $index['found'][$name][$key] ); }
			}
			$files = $this->files( $this->folders[$key]['path'] );
			for ( ; $index['file'] < count( $files ); $index['file']++ ) {
				if ( $has_read && microtime( true ) > $until ) { break 2; }
				if ( !$is_skipping ) { $this->read( $files[ $index['file'] ], $key, $wanted, $starts, $index['found'] ); }
				$has_read = true;
				$is_skipping = false;
			}
			$index['file'] = 0;
			$index['done'][$key] = $this->signature( $this->folders[$key] );
			$index['round'][$key] = 1;
			if ( microtime( true ) > $until ) { break; }
		}
		if ( !$this->left( $index, $names ) ) {
			$index = array_merge( $index, [ 'looked' => array_values( $names ), 'now' => [], 'round' => [] ] );
		}
		$index['found'] = array_filter( $index['found'] );
		$index['done'] = array_intersect_key( $index['done'], $this->folders );
		update_option( self::OPTION, $index, false );
		delete_option( self::TRIES );
		$this->found = $this->certain = null;
		return $this->progress( $names );
	}

	// "edd_sl_" => every name which starts with it.
	private function starts( $names ) {
		$starts = [];
		foreach ( $names as $name ) {
			$name = (string)$name;
			for ( $i = 5; $i < strlen( $name ); $i++ ) {
				if ( strpos( '_-.', $name[ $i - 1 ] ) !== false ) { $starts[ substr( $name, 0, $i ) ][] = $name; }
			}
		}
		return $starts;
	}

	private function files( $path ) {
		if ( is_file( $path ) ) { return [ $path ]; }
		$real = realpath( $path );
		if ( !$real ) { return []; }
		$files = [];
		$skip = [ 'node_modules', '.git', 'tests', 'test', 'languages' ];
		$inside = new RecursiveCallbackFilterIterator( new RecursiveDirectoryIterator( $real, FilesystemIterator::SKIP_DOTS ), function ( $file ) use ( $skip ) {
			return $file->isDir() ? !in_array( $file->getFilename(), $skip, true ) : strtolower( $file->getExtension() ) === 'php' && $file->getSize() < 3 * MB_IN_BYTES;
		} );
		foreach ( new RecursiveIteratorIterator( $inside, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ) as $file ) {
			$files[] = $file->getPathname();
		}
		sort( $files );
		return $files;
	}

	// Scores: how many times the code names it, or 0.1 when only its beginning is there ('edd_sl_' . $hash).
	private function read( $file, $key, $wanted, $starts, &$found ) {
		$code = (string)@file_get_contents( $file );
		$add = function ( $name, $score ) use ( $key, &$found ) {
			$found[$name][$key] = min( 99, round( ( $found[$name][$key] ?? 0 ) + $score, 1 ) );
		};
		if ( preg_match_all( '/[\'"`}> ](_?[a-zA-Z0-9][\w\-.]{2,190})(?=[\'"`{ ;(])/', $code, $matches ) ) {
			$words = array_count_values( $matches[1] );
			// "step_12" in the code is one of "step_…".
			foreach ( $words as $word => $times ) {
				$fold = strpbrk( (string)$word, '0123456789' ) ? Meow_DBCLNR_Names::fold( $word ) : $word;
				if ( $fold !== $word && isset( $wanted[$fold] ) ) { $words[$fold] = ( $words[$fold] ?? 0 ) + $times; }
			}
			foreach ( array_intersect_key( $words, $wanted ) as $name => $times ) {
				// A plain word like "color" is in every plugin: it only counts where WordPress is asked for it.
				if ( strpbrk( trim( $name, '_-.' ), '_-.' ) || preg_match( self::CALLS . preg_quote( $name, '/' ) . '[\'"]/', $code ) ) {
					$add( $name, min( 5, $times ) );
				}
			}
			// A widget called "about-me" is saved as "widget_about-me". Without a name, it takes the one
			// of its class.
			if ( strpos( $code, 'Widget' ) !== false ) {
				foreach ( array_change_key_case( $words ) as $word => $times ) {
					if ( isset( $wanted["widget_$word"] ) ) { $add( "widget_$word", 1 ); }
				}
			}
			foreach ( array_intersect_key( $starts, $words ) as $word => $list ) {
				if ( preg_match( self::$generic, $word ) ) { continue; }
				foreach ( $list as $name ) { $add( $name, 0.1 ); }
			}
		}
	}
}

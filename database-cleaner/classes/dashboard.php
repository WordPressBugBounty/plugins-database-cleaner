<?php

// The first screen: whose the database is, what can go, and what was cleaned and can come back.
class Meow_DBCLNR_Dashboard
{
	private $core = null;
	private $admin = null;
	private $owners = null;
	private $cleaner = null;
	private $more = 0; // Names which are too many to be shown.
	private $namespace = 'database-cleaner/v1';

	public function __construct( $core, $admin ) {
		$this->core = $core;
		$this->admin = $admin;
		$this->owners = new Meow_DBCLNR_Owners( $core, $core->support );
		$this->cleaner = Meow_DBCLNR_Cleaner::make( $core );
		add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
	}

	function rest_api_init() {
		$routes = [
			[ 'GET', 'dashboard', 'get_dashboard' ],
			[ 'GET', 'dashboard/kept', 'get_undo' ],
			[ 'GET', 'dashboard/owner', 'get_owner' ],
			[ 'POST', 'dashboard/read', 'read_code' ],
			[ 'POST', 'dashboard/count', 'count' ],
			[ 'POST', 'dashboard/clean', 'clean' ],
			[ 'POST', 'dashboard/step', 'step' ],
		];
		if ( $this->can_undo() ) {
			$routes[] = [ 'POST', 'dashboard/undo', 'undo' ];
			$routes[] = [ 'POST', 'dashboard/forget', 'forget' ];
		}
		foreach ( $routes as list( $method, $path, $callback ) ) {
			register_rest_route( $this->namespace, "/$path", array(
				'methods' => $method,
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => function ( $request ) use ( $callback ) {
					try {
						return new WP_REST_Response( [ 'success' => true, 'data' => $this->$callback( $request ) ], 200 );
					}
					catch ( Throwable $e ) {
						return new WP_REST_Response( [ 'success' => false, 'message' => $e->getMessage() ], 500 );
					}
				},
			) );
		}
	}

	/* #region What is in the database */

	// Every thing of the database, without its owner: [ kind, name, bytes, … ].
	private function things() {
		global $wpdb;
		$things = [];
		$this->more = 0;
		wp_raise_memory_limit( 'admin' );
		// See get_tables_size() for the cache of MySQL 8.
		$expiry = $wpdb->get_row( "SHOW SESSION VARIABLES LIKE 'information_schema_stats_expiry'" );
		if ( $expiry ) { $wpdb->query( 'SET SESSION information_schema_stats_expiry = 0' ); }
		$tables = $wpdb->get_results( $wpdb->prepare( "SELECT TABLE_NAME AS name, DATA_LENGTH + INDEX_LENGTH AS bytes, TABLE_ROWS AS total
			FROM information_schema.TABLES WHERE table_schema = %s AND TABLE_TYPE = 'BASE TABLE'", DB_NAME ), ARRAY_A );
		if ( $expiry ) { $wpdb->query( $wpdb->prepare( 'SET SESSION information_schema_stats_expiry = %d', $expiry->Value ) ); }
		foreach ( $tables as $table ) {
			if ( $table['name'] === $wpdb->prefix . 'dbclnr_undo_tmp' || !$this->admin->can_access_table( $table['name'] ) ) { continue; }
			$things[] = [ 'kind' => 'table', 'name' => $table['name'], 'bytes' => (int)$table['bytes'], 'rows' => (int)$table['total'] ];
		}
		list( $options, $this->more ) = Meow_DBCLNR_Names::lines( "SELECT option_name, 1, LENGTH(option_value), IF(autoload IN ('yes', 'on', 'auto', 'auto-on'), LENGTH(option_value) + 1, 0) FROM $wpdb->options
			WHERE option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%' AND option_name NOT LIKE 'dbclnr\\_undo\\_%' ORDER BY option_name" );
		foreach ( $options as $option ) {
			// One more byte in the query, so that an empty option can be loaded too.
			$loaded = max( 0, $option['loaded'] - 1 );
			$things[] = [ 'kind' => 'option', 'autoload' => $option['loaded'] > 0, 'loaded' => $loaded ] + array_diff_key( $option, [ 'rows' => 1 ] );
		}
		$hooks = [];
		foreach ( _get_cron_array() ?: [] as $jobs ) { $hooks = array_merge( $hooks, array_keys( $jobs ) ); }
		foreach ( array_count_values( $hooks ) as $hook => $count ) {
			$things[] = [ 'kind' => 'cron', 'name' => (string)$hook, 'bytes' => 0, 'rows' => $count ];
		}
		foreach ( $wpdb->get_results( "SELECT post_type AS name, COUNT(*) AS total FROM $wpdb->posts GROUP BY post_type", ARRAY_A ) as $type ) {
			$things[] = [ 'kind' => 'post_type', 'name' => $type['name'], 'bytes' => 0, 'rows' => (int)$type['total'] ];
		}
		// On a network, the users belong to every site.
		foreach ( $this->core->can_access_network() ? [ 'postmeta', 'usermeta' ] : [ 'postmeta' ] as $table ) {
			list( $metas, $more ) = Meow_DBCLNR_Names::lines( "SELECT meta_key, COUNT(*), SUM(LENGTH(meta_value)), 0 FROM {$wpdb->$table} WHERE meta_key <> '' GROUP BY meta_key ORDER BY meta_key" );
			$this->more += $more;
			foreach ( $metas as $meta ) {
				$things[] = [ 'kind' => 'metadata', 'in' => $table ] + array_diff_key( $meta, [ 'loaded' => 1 ] );
			}
		}
		return $things;
	}

	private function names( $things ) {
		// Not ours: reading the code saves an option, which would be a new name to look for.
		return array_values( array_unique( array_filter( array_map( array( $this->owners, 'bare' ), $things ), function ( $name ) { return strpos( $name, 'dbclnr_' ) !== 0; } ) ) );
	}

	// The names nobody claims, by their beginning: "laecho-…" says more than 290 lines.
	private function start_of( $name ) {
		if ( preg_match( '/^(_?[a-z]*[_\-]?)[a-f0-9]{24,}$/', $name, $match ) ) { return $match[1] . '#'; }
		return preg_match( '/^([_!]*[A-Za-z0-9]{2,}[_\-.:])/', $name, $match ) ? $match[1] : $name;
	}

	private function groups( $things ) {
		global $wpdb;
		$groups = [];
		foreach ( $things as $thing ) {
			$unknown = $thing['verdict'] === 'unknown';
			$key = $unknown ? '?' . $this->start_of( $this->owners->bare( $thing ) ) : $thing['owner'];
			if ( !isset( $groups[$key] ) ) {
				$groups[$key] = [ 'key' => $key, 'name' => $unknown ? substr( $key, 1 ) : '', 'verdict' => 'unknown', 'presence' => null, 'bytes' => 0, 'autoload' => 0, 'pro' => 0, 'total' => 0, 'counts' => [], 'items' => [] ];
			}
			$group = &$groups[$key];
			// The strongest answer speaks for the owner: one thing in use, and it is in use.
			$order = [ 'unknown' => 0, 'leftover' => 1, 'careful' => 2, 'keep' => 3 ];
			$verdict = $thing['presence'] === 'gone' ? 'leftover' : $thing['verdict'];
			if ( $order[$verdict] >= $order[ $group['verdict'] ] ) {
				$group['verdict'] = $verdict;
				$group['presence'] = $thing['presence'];
			}
			// Options and metadata are inside WordPress' tables, which already count for WordPress.
			$group['bytes'] += $thing['bytes'];
			$group['autoload'] += $thing['loaded'] ?? 0;
			$many = $thing['many'] ?? 1;
			$group['total'] += $many;
			$group['pro'] += !empty( $thing['pro'] ) ? $many : 0;
			$group['counts'][ $thing['kind'] ] = ( $group['counts'][ $thing['kind'] ] ?? 0 ) + $many;
			$group['items'][] = array_filter( array_diff_key( $thing, [ 'owner' => 1, 'name' => 1, 'bytes' => 1, 'loaded' => 1, 'sample' => 1 ] ) ) + [ 'name' => $thing['name'], 'bytes' => $thing['bytes'] ];
			unset( $group );
		}
		$inside = 0;
		foreach ( $things as $thing ) {
			if ( $thing['kind'] !== 'table' && ( $thing['owner'] ?? '' ) !== 'wordpress' ) { $inside += $thing['bytes']; }
			if ( $thing['kind'] !== 'table' && ( $thing['owner'] ?? '' ) === 'wordpress' ) { $groups['wordpress']['bytes'] -= $thing['bytes']; }
		}
		if ( isset( $groups['wordpress'] ) ) { $groups['wordpress']['bytes'] = max( 0, $groups['wordpress']['bytes'] - $inside ); }
		foreach ( $groups as $key => &$group ) {
			if ( $group['verdict'] !== 'unknown' ) {
				$group['name'] = $key === 'elsewhere' ? __( 'Another site in this database', 'database-cleaner' ) : $this->owners->name_of( $key );
			}
			usort( $group['items'], function ( $a, $b ) { return $b['bytes'] <=> $a['bytes'] ?: strcmp( $a['name'], $b['name'] ); } );
		}
		unset( $group );
		uasort( $groups, function ( $a, $b ) { return $b['bytes'] <=> $a['bytes']; } );
		return array_values( $groups );
	}

	private function get_dashboard() {
		$this->cleaner->expire();
		$things = $this->things();
		$reading = $this->owners->code()->progress( $this->names( $things ) );
		$things = $this->owners->describe_all( $things );
		$groups = $this->groups( $things );
		$autoload = $named = $total = 0;
		foreach ( $things as $thing ) {
			$autoload += $thing['loaded'] ?? 0;
			$total += $thing['many'] ?? 1;
			$named += $thing['verdict'] !== 'unknown' ? $thing['many'] ?? 1 : 0;
		}
		foreach ( $groups as &$group ) {
			$group['lines'] = count( $group['items'] );
			// Nobody reads 600 lines of what must stay: get_owner() gives them when asked.
			if ( $group['verdict'] !== 'leftover' ) { $group['items'] = $group['verdict'] === 'unknown' ? array_slice( $group['items'], 0, 200 ) : []; }
		}
		return [
			'size' => array_sum( array_map( function ( $thing ) { return $thing['kind'] === 'table' ? $thing['bytes'] : 0; }, $things ) ),
			'autoload' => $autoload, 'things' => $total + $this->more, 'named' => $named, 'more' => $this->more,
			'groups' => $groups, 'reading' => $reading,
			'undo' => $this->get_undo(),
			'registered' => $this->admin->is_registered(),
		];
	}

	private function get_owner( $request ) {
		$key = (string)$request->get_param( 'key' );
		foreach ( $this->groups( $this->owners->describe_all( $this->things() ) ) as $group ) {
			if ( $group['key'] === $key ) { return $group; }
		}
		throw new Exception( __( 'This is not in the database anymore.', 'database-cleaner' ) );
	}

	// Counting takes time on a large site: what doesn't fit in a few seconds is asked again. When nobody
	// asked for it (quick), a count which takes too long is stopped and is null.
	private function count( $request ) {
		global $wpdb;
		$until = microtime( true ) + 3;
		$left = array_slice( array_values( array_unique( array_map( 'strval', (array)$request->get_param( 'items' ) ) ) ), 0, 500 );
		$counts = [];
		$limit = $request->get_param( 'quick' ) ? $this->limit_queries( 4 ) : null;
		$shows = $limit ? $wpdb->suppress_errors() : false;
		while ( $left && ( !$counts || microtime( true ) < $until ) ) {
			$item = array_shift( $left );
			$wpdb->last_error = '';
			$count = $this->core->get_entry_count( $item );
			$counts[$item] = $limit && $wpdb->last_error ? null : (int)$count;
		}
		if ( $limit ) {
			$wpdb->suppress_errors( $shows );
			$wpdb->query( $limit );
		}
		return [ 'counts' => (object)$counts, 'left' => $left ];
	}

	// The server stops the reads which take longer than this. Returns the query which puts it back, or
	// null when the server can't do it (MySQL before 5.7.8). MySQL counts in milliseconds, MariaDB in seconds.
	private function limit_queries( $seconds ) {
		global $wpdb;
		foreach ( [ 'max_execution_time' => $seconds * 1000, 'max_statement_time' => $seconds ] as $name => $value ) {
			$before = $wpdb->get_row( "SHOW SESSION VARIABLES LIKE '$name'" );
			if ( !$before ) { continue; }
			$wpdb->query( "SET SESSION $name = $value" );
			return "SET SESSION $name = " . ( $before->Value + 0 );
		}
		return null;
	}

	public function read_code() {
		return $this->owners->code()->step( $this->names( $this->things() ) );
	}

	/* #endregion */

	/* #region Cleaning and undo */

	private function get_undo() {
		$batches = $this->can_undo() ? array_filter( $this->cleaner->all(), function ( $batch ) { return $batch['keeps']; } ) : [];
		return [ 'keeps' => $this->cleaner->keeps(), 'days' => $this->cleaner->days(), 'problem' => $this->cleaner->problem(),
			'batches' => array_map( array( $this->cleaner, 'summary' ), array_slice( array_values( $batches ), 0, 50 ) ) ];
	}

	// What was kept can come back even once the license has ended.
	private function can_undo() {
		return $this->cleaner instanceof MeowPro_DBCLNR_Undo;
	}

	// What a browser asks to clean, checked again here: the screen may be old, or it may not be ours.
	public function check_parts( $parts, $is_auto = false ) {
		global $wpdb;
		// What WordPress leaves behind has its own rules: no need to look for the owner of everything.
		$is_simple = !array_filter( (array)$parts, function ( $part ) { return ( $part['kind'] ?? '' ) !== 'entries'; } );
		$things = $is_simple ? [] : $this->things();
		$known = [];
		foreach ( $this->owners->describe_all( $things ) as $thing ) { $known[ $thing['kind'] ][ $thing['name'] ][] = $thing; }
		$checked = [];
		foreach ( (array)$parts as $part ) {
			$kind = $part['kind'] ?? '';
			if ( $kind === 'entries' ) {
				$item = (string)( $part['item'] ?? '' );
				if ( ( !isset( Meow_DBCLNR_Queries::$GET[$item] ) && !$this->core->get_item_param( $item ) ) || !$this->admin->valid_item_operation( $item, $is_auto ) ) {
					throw new Exception( sprintf( __( '%s cannot be cleaned.', 'database-cleaner' ), $item ) );
				}
				$checked[] = [ 'kind' => 'entries', 'item' => $item ];
				continue;
			}
			if ( !in_array( $kind, [ 'table', 'option', 'cron', 'metadata' ], true ) || !is_array( $part['names'] ?? null ) ) {
				throw new Exception( __( 'This cannot be cleaned.', 'database-cleaner' ) );
			}
			$names = [];
			foreach ( array_unique( array_map( 'strval', $part['names'] ) ) as $name ) {
				// Nothing: it is gone since the screen was shown. Two: posts and users can have the same metadata.
				foreach ( $known[$kind][$name] ?? [] as $thing ) {
					$valid = $kind === 'table' ? $this->admin->valid_deletable_table_name( $name ) : ( $kind === 'metadata' || strpos( $name, 'dbclnr_' ) !== 0 );
					if ( !$valid || $thing['verdict'] === 'keep' || $thing['owner'] === 'elsewhere' || $thing['owner'] === 'wordpress' ) {
						throw new Exception( sprintf( __( '%s is in use, so it was not cleaned.', 'database-cleaner' ), $name ) );
					}
					if ( !$this->owners->code()->is_certain( $this->owners->bare( $thing ) ) ) {
						throw new Exception( __( 'Your plugins are still being read. Wait until it is done, so that nothing in use is cleaned.', 'database-cleaner' ) );
					}
					$in = $thing['in'] ?? '';
					$names[$in] = array_merge( $names[$in] ?? [], empty( $thing['many'] ) ? [ $name ] : $this->members( $thing ) );
				}
			}
			foreach ( array_filter( $names ) as $in => $list ) {
				$checked[] = $kind === 'metadata' ? [ 'kind' => 'meta', 'in' => $in, 'names' => $list ] : [ 'kind' => $kind, 'names' => $list ];
			}
		}
		if ( !$checked ) { throw new Exception( __( 'There is nothing left to clean here.', 'database-cleaner' ) ); }
		return $checked;
	}

	// The real names behind a line which stands for many. The line got its answer from one of them, so
	// the owner of each one is looked for again: what is in use stays. A huge family takes several cleanups.
	private function members( $thing ) {
		global $wpdb;
		$is_option = $thing['kind'] === 'option';
		$names = Meow_DBCLNR_Names::members( $is_option ? $wpdb->options : $wpdb->{ $thing['in'] }, $is_option ? 'option_name' : 'meta_key', $thing['name'], 5000 );
		return array_values( array_filter( $names, function ( $name ) use ( $thing ) {
			$answer = $this->owners->describe( $thing['kind'], $name );
			return $answer['verdict'] === $thing['verdict'] && $answer['owner'] === $thing['owner'];
		} ) );
	}

	private function clean( $request ) {
		$is_auto = (bool)$request->get_param( 'auto' );
		$parts = $this->check_parts( $request->get_param( 'parts' ), $is_auto );
		$keeps = $this->cleaner->keeps() && !$request->get_param( 'for_good' );
		// The screen asks what to do: nothing was deleted yet.
		$problem = $keeps ? $this->cleaner->problem( $parts ) : null;
		if ( $problem ) { return [ 'state' => 'cannot_keep', 'why' => $problem ]; }
		$label = mb_substr( sanitize_text_field( (string)$request->get_param( 'label' ) ), 0, 120 );
		$batch = $this->cleaner->start( $label ?: __( 'Cleanup', 'database-cleaner' ), $parts, $is_auto ? 'auto' : 'manual', $keeps );
		return $this->cleaner->summary( $this->cleaner->step( $batch['id'], 3 ) );
	}

	private function step( $request ) {
		return $this->cleaner->summary( $this->cleaner->step( $request->get_param( 'id' ), 3, (bool)$request->get_param( 'stop' ) ) );
	}

	private function undo( $request ) {
		return $this->cleaner->summary( $this->cleaner->restore( $request->get_param( 'id' ), 3 ) );
	}

	private function forget( $request ) {
		$this->cleaner->forget( $request->get_param( 'id' ) );
		return true;
	}

	/* #endregion */
}

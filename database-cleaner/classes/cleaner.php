<?php

// Cleans, in steps of a few seconds: call step() until 'state' stops saying 'cleaning'.
//
// What is deleted is what was read, by primary key, never "whatever the query matches now". The
// deletion and the progress (one option, dbclnr_undo_batch_<id>) are in the same transaction, so a
// request which dies halfway leaves either both or none.
//
// Here, what is cleaned is gone for good. MeowPro_DBCLNR_Undo keeps it.
class Meow_DBCLNR_Cleaner
{
	const BATCH = 'dbclnr_undo_batch_';
	const CHUNK = 4194304; // Bytes of rows handled at once.
	const SEARCH = 5000; // Entries found at once.

	protected $core = null;
	protected $deadline = 0;
	private $found = [];
	private $options = [];

	// What goes with a post, a comment or a term when it is deleted: [ table, column, condition ].
	protected $children = [
		'posts' => [
			[ 'postmeta', 'post_id', '' ], [ 'term_relationships', 'object_id', '' ], [ 'comments', 'comment_post_ID', '' ],
			[ 'posts', 'post_parent', "AND post_type = 'revision'" ],
		],
		'comments' => [ [ 'commentmeta', 'comment_id', '' ] ],
		'terms' => [ [ 'termmeta', 'term_id', '' ] ],
	];

	public function __construct( $core ) {
		$this->core = $core;
	}

	// The one of this edition.
	public static function make( $core ) {
		return class_exists( 'MeowPro_DBCLNR_Undo' ) ? new MeowPro_DBCLNR_Undo( $core ) : new Meow_DBCLNR_Cleaner( $core );
	}

	/* #region What the Undo changes */

	// Can what is cleaned from now on come back?
	public function keeps() {
		return false;
	}

	// How long a cleanup is remembered. Without the Undo, only until it is done.
	public function days() {
		return 1;
	}

	// Why these can't be cleaned, or null. Asked before anything is deleted, so the screen can say it.
	public function problem( $parts = [] ) {
		return null;
	}

	// Called with everything that is about to be deleted. Returns the number of this block.
	protected function keep( &$batch, $record ) {
		return $batch['blocks']++;
	}

	protected function discard( $id ) {
		delete_option( self::BATCH . $id );
	}

	// A cleanup which was interrupted, and that nobody came back to.
	public function expire() {
		foreach ( $this->all() as $batch ) {
			if ( $batch['expires'] < time() ) { $this->discard( $batch['id'] ); }
		}
	}

	/* #endregion */

	/* #region Cleanups */

	// $parts: a list of [ 'kind' => 'entries', 'item' => 'posts_revision' ],
	// [ 'kind' => 'table' | 'option' | 'cron', 'names' => [...] ] or
	// [ 'kind' => 'metadata', 'table' => 'wp_postmeta', 'ids' => [...] ].
	// The caller checks that they may be deleted (see Dashboard::check_parts).
	// $keeps: false to delete for good what can't be kept, once people said yes to that.
	public function start( $label, $parts, $source = 'manual', $keeps = null ) {
		$keeps = $keeps ?? $this->keeps();
		$problem = $keeps ? $this->problem( $parts ) : null;
		if ( $problem ) {
			throw new Exception( $problem );
		}
		global $wpdb;
		$at = microtime( true );
		$now = (int) $at;
		$batch = [
			// Sorted by id, the latest is first: two cleanups can start within the same second.
			'id' => gmdate( 'ymdHis', $now ) . '-' . sprintf( '%05x', ( $at - $now ) * 1000000 ) . substr( bin2hex( random_bytes( 4 ) ), 1 ),
			'label' => $label, 'source' => $source, 'user' => get_current_user_id(),
			'created' => $now, 'updated' => $now, 'expires' => $now + $this->days() * DAY_IN_SECONDS,
			'prefix' => $wpdb->prefix, 'state' => 'cleaning', 'keeps' => $keeps,
			'parts' => array_values( $parts ), 'part' => 0, 'cursor' => null,
			'size' => 0, 'blocks' => 0, 'tables' => [],
			'counts' => [], 'names' => [], 'bytes' => 0, 'autoload' => 0, 'skipped' => [],
		];
		add_option( self::BATCH . $batch['id'], $batch, '', false );
		return $batch;
	}

	public function get( $id ) {
		$batch = preg_match( '/^[0-9]{12}-[a-f0-9]{12}$/', (string)$id ) ? get_option( self::BATCH . $id ) : null;
		if ( !is_array( $batch ) ) {
			throw new Exception( __( 'This cleanup does not exist anymore.', 'database-cleaner' ) );
		}
		return $batch;
	}

	// The most recent first.
	public function all() {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_name DESC", $wpdb->esc_like( self::BATCH ) . '%' ) );
		return array_values( array_filter( array_map( 'get_option', $names ), 'is_array' ) );
	}

	// What the screens need to know about it.
	public function summary( $batch ) {
		$shown = array_intersect_key( $batch, array_flip( [ 'id', 'label', 'source', 'created', 'expires', 'state', 'keeps', 'sweeper_off', 'counts', 'bytes', 'autoload', 'size', 'names',
			'skipped', 'back', 'missed', 'missed_count', 'error', 'block', 'blocks', 'part' ] ) );
		return $shown + [ 'parts' => count( $batch['parts'] ), 'items' => array_values( array_filter( array_column( $batch['parts'], 'item' ) ) ) ];
	}

	protected function save( $batch ) {
		$batch['updated'] = time();
		update_option( self::BATCH . $batch['id'], $batch, false );
	}

	protected function locked( $callback ) {
		global $wpdb;
		$name = 'dbclnr_undo_' . md5( DB_NAME . $wpdb->prefix );
		// '0' means taken. Clusters like Galera may refuse the function altogether (null): go on.
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ) === '0' ) {
			throw new Exception( __( 'Another cleanup is running. Wait until it is done.', 'database-cleaner' ) );
		}
		// UTC, so that a timestamp column comes back as it was after a clock change. Strict, so that
		// a value which doesn't fit is an error instead of being cut in silence.
		$session = $wpdb->get_row( 'SELECT @@SESSION.sql_mode AS m, @@SESSION.time_zone AS z, @@SESSION.foreign_key_checks AS f', ARRAY_A );
		$wpdb->query( "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,STRICT_ALL_TABLES', SESSION time_zone = '+00:00', SESSION foreign_key_checks = 0" );
		ignore_user_abort( true );
		try {
			return $callback();
		}
		finally {
			$wpdb->query( $wpdb->prepare( 'SET SESSION sql_mode = %s, SESSION time_zone = %s, SESSION foreign_key_checks = %d', $session['m'], $session['z'], $session['f'] ) );
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
			$this->flush_caches();
		}
	}

	protected function flush_caches() {
		$groups = [ 'posts', 'post_meta', 'comment', 'comment_meta', 'terms', 'term_meta', 'users', 'user_meta', 'options', 'site-options', 'transient' ];
		if ( wp_using_ext_object_cache() && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			array_map( 'wp_cache_flush_group', $groups );
			return;
		}
		wp_cache_flush();
	}

	protected function time_left() {
		return microtime( true ) < $this->deadline;
	}

	protected function strings( $values ) {
		global $wpdb;
		return implode( ',', array_map( function ( $value ) use ( $wpdb ) { return $wpdb->prepare( '%s', $value ); }, $values ) );
	}

	/* #endregion */

	/* #region Cleaning */

	// $stop: finish now, with what is done.
	public function step( $id, $seconds = 4, $stop = false ) {
		return $this->locked( function () use ( $id, $seconds, $stop ) {
			$batch = $this->get( $id );
			if ( $stop ) { $batch['parts'] = []; }
			$this->deadline = microtime( true ) + $seconds;
			$this->found = [];
			$this->options = $this->core->get_all_options();
			if ( $batch['state'] !== 'cleaning' ) {
				return $batch;
			}
			try {
				$this->clean( $batch );
			}
			catch ( Throwable $e ) {
				// What is kept can be undone, so it stays. Otherwise there is nothing to say.
				$batch = $this->get( $id );
				if ( $batch['blocks'] && $batch['keeps'] ) {
					$this->save( $batch = array_merge( $batch, [ 'state' => 'stopped', 'error' => $e->getMessage() ] ) );
				}
				else {
					$this->discard( $id );
				}
				throw $e;
			}
			return $batch;
		} );
	}

	protected function clean( &$batch ) {
		do {
			$part = $batch['parts'][ $batch['part'] ] ?? null;
			if ( !$part ) {
				$batch['parts'] = [];
				$batch['state'] = !$batch['blocks'] ? 'nothing' : ( $batch['keeps'] ? 'kept' : 'gone' );
				$this->save( $batch );
				if ( $batch['state'] !== 'kept' ) { $this->discard( $batch['id'] ); }
				if ( $batch['blocks'] ) { $this->core->log( "✅ Cleaned '{$batch['label']}' (" . array_sum( $batch['counts'] ) . ')' ); }
				break;
			}
			if ( !$this->{ 'clean_' . $part['kind'] }( $batch, $part ) ) {
				$batch['part']++;
				$batch['cursor'] = null;
				$this->save( $batch );
			}
		} while ( $this->time_left() );
	}

	// Each clean_* does a bit of its part and returns true while there is more to do.

	protected function clean_entries( &$batch, $part ) {
		// Each search reads the whole table, which is long on a large site: one search for many batches.
		if ( empty( $this->found[1] ) ) {
			$this->found = $this->find_entries( $part['item'], self::SEARCH );
		}
		list( $table, $keys, $orphans ) = $this->found;
		if ( !$keys ) {
			return false;
		}
		$limit = max( 1, min( 500, (int)$this->options['bulk_batch_size'] ) );
		$this->found[1] = array_slice( $keys, $limit );
		$this->take( $batch, $table, array_slice( $keys, 0, $limit ), $orphans, $part['item'] );
		return true;
	}

	protected function clean_option( &$batch, $part ) {
		global $wpdb;
		$at = (int)$batch['cursor'];
		$names = array_slice( $part['names'], $at, 100 );
		if ( !$names ) {
			return false;
		}
		$keys = $wpdb->get_col( "SELECT option_id FROM $wpdb->options WHERE option_name IN (" . $this->strings( $names ) . ')' );
		$batch['cursor'] = $at + count( $names );
		$this->take( $batch, 'options', $keys, false, 'option' );
		return true;
	}

	protected function clean_metadata( &$batch, $part ) {
		global $wpdb;
		$at = (int)$batch['cursor'];
		$ids = array_map( 'intval', array_slice( $part['ids'], $at, 500 ) );
		if ( !$ids ) {
			return false;
		}
		$batch['cursor'] = $at + count( $ids );
		$this->take( $batch, $part['table'] === $wpdb->usermeta ? 'usermeta' : 'postmeta', $ids, false, 'metadata' );
		return true;
	}

	// Every metadata with these keys.
	protected function clean_meta( &$batch, $part ) {
		global $wpdb;
		$name = $part['in'] === 'usermeta' ? 'usermeta' : 'postmeta';
		$id = $name === 'usermeta' ? 'umeta_id' : 'meta_id';
		$ids = $wpdb->get_col( "SELECT $id FROM {$wpdb->$name} WHERE meta_key IN (" . $this->strings( $part['names'] ) . ') LIMIT 500' );
		if ( !$ids ) {
			return false;
		}
		$this->take( $batch, $name, $ids, false, 'metadata' );
		return true;
	}

	// WordPress' whole list of jobs is one option: every event of these hooks goes at once.
	protected function clean_cron( &$batch, $part ) {
		$crons = _get_cron_array() ?: [];
		$events = [];
		foreach ( $crons as $time => $hooks ) {
			foreach ( array_intersect( array_keys( $hooks ), $part['names'] ) as $hook ) {
				foreach ( $hooks[$hook] as $key => $event ) {
					$events[] = [ $time, $hook, $key, serialize( $event ) ];
				}
				unset( $crons[$time][$hook] );
			}
			if ( !$crons[$time] ) { unset( $crons[$time] ); }
		}
		if ( $events ) {
			$this->keep( $batch, [ 'type' => 'crons', 'events' => $events ] );
			$this->count( $batch, 'cron', count( $events ), strlen( serialize( $events ) ), array_unique( array_column( $events, 1 ) ) );
			$this->save( $batch );
			_set_cron_array( $crons );
		}
		return false;
	}

	protected function clean_table( &$batch, $part ) {
		$at = (int)$batch['cursor'];
		$table = $part['names'][$at] ?? null;
		if ( $table === null ) {
			return false;
		}
		$batch['cursor'] = $at + 1;
		try {
			$this->check_table( $table, $part['names'] );
			$this->keep( $batch, [ 'type' => 'table', 'table' => $table ] );
			$this->count( $batch, 'table', 1, $this->table_size( $table ), [ $table ] );
			Meow_DBCLNR_Rows::run( 'DROP TABLE ' . Meow_DBCLNR_Rows::quote( $table ) );
			Meow_DBCLNR_Rows::forget( $table );
		}
		catch ( Meow_DBCLNR_Skip $e ) {
			$batch['skipped'][] = [ 'table', $table, $e->getMessage() ];
		}
		$this->save( $batch );
		return true;
	}

	// Returns how to create it, or says why it is left alone.
	protected function check_table( $table, $together ) {
		global $wpdb;
		Meow_DBCLNR_Rows::forget( $table );
		$create = $wpdb->get_row( 'SHOW CREATE TABLE ' . Meow_DBCLNR_Rows::quote( $table ), ARRAY_N );
		if ( !$create || strpos( $create[1], 'CREATE TABLE' ) !== 0 ) {
			throw new Meow_DBCLNR_Skip( __( 'It is not a table (or it is already gone).', 'database-cleaner' ) );
		}
		$linked = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT table_name FROM information_schema.KEY_COLUMN_USAGE WHERE referenced_table_schema = %s AND referenced_table_name = %s', DB_NAME, $table ) );
		if ( array_diff( $linked, $together ) ) {
			throw new Meow_DBCLNR_Skip( sprintf( __( 'Another table needs it (%s).', 'database-cleaner' ), implode( ', ', array_diff( $linked, $together ) ) ) );
		}
		return $create[1];
	}

	protected function table_size( $table ) {
		global $wpdb;
		return (int)$wpdb->get_var( $wpdb->prepare( 'SELECT data_length + index_length FROM information_schema.TABLES WHERE table_schema = %s AND table_name = %s', DB_NAME, $table ) );
	}

	protected function count( &$batch, $kind, $count, $bytes, $names = [] ) {
		if ( $kind ) { $batch['counts'][$kind] = ( $batch['counts'][$kind] ?? 0 ) + $count; }
		$batch['bytes'] += $bytes;
		foreach ( $names as $name ) {
			if ( count( $batch['names'] ) < 200 ) { $batch['names'][] = [ $kind, $name ]; }
		}
	}

	// The next rows of a cleanup item, chosen by the same queries as its count:
	// [ table, primary keys, whether they are orphans ].
	protected function find_entries( $item, $limit ) {
		global $wpdb;
		$age = $this->options['aga_threshold'];
		$age = $age === 'none' ? 0 : $age;
		$param = $this->core->get_item_param( $item );
		if ( $param ) {
			list( $type, $status, $before ) = $this->core->calculate_posts_query_parameters( $param['value'], null, $age );
			return [ 'posts', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_modified < %s $type $status LIMIT %d", $before->format( 'Y-m-d H:i:s' ), $limit ) ), false ];
		}
		if ( !isset( Meow_DBCLNR_Queries::$GET[$item] ) ) {
			throw new Exception( __( 'This item does not exists.', 'database-cleaner' ) );
		}
		$tables = [
			'posts_metadata_orphaned_term_meta' => 'termmeta', 'posts_metadata_duplicated_term_meta' => 'termmeta',
			'posts_metadata_orphaned_term_relationship' => 'term_relationships', 'posts_metadata_unused_terms' => 'terms',
			'comments_orphaned_comments_meta' => 'commentmeta', 'comments_duplicated_comments_meta' => 'commentmeta',
		];
		foreach ( [ 'posts_metadata_' => 'postmeta', 'posts_' => 'posts', 'users_' => 'usermeta', 'comments_' => 'comments', 'options_' => 'options' ] as $start => $name ) {
			if ( strpos( $item, $start ) === 0 ) {
				$table = $tables[$item] ?? $name;
				break;
			}
		}
		$key = Meow_DBCLNR_Rows::primary_key( $wpdb->$table );
		// These queries read whole rows, and the contents of 5,000 posts may not fit in the memory.
		$only_keys = function ( $sql ) use ( $key ) {
			return preg_replace_callback( '/^(\s*SELECT\s+)(\w+\.)?\*(?=\s+FROM\s)/i', function ( $match ) use ( $key ) {
				return $match[1] . implode( ', ', array_map( function ( $name ) use ( $match ) { return ( $match[2] ?? '' ) . Meow_DBCLNR_Rows::quote( $name ); }, $key ) );
			}, $sql );
		};
		new Meow_DBCLNR_Queries();
		add_filter( 'query', $only_keys );
		try {
			$rows = apply_filters( 'dbclnr_get_queries', [] )[$item]( 0, $limit, $age );
		}
		finally {
			remove_filter( 'query', $only_keys );
		}
		$rows = array_map( function ( $row ) { return $row instanceof WP_Post ? [ 'ID' => $row->ID ] : (array)$row; }, $rows ?: [] );
		if ( $item === 'options_expired_transients' ) {
			$names = [];
			foreach ( $rows as $row ) {
				array_push( $names, '_transient_' . $row['option_name'], '_transient_timeout_' . $row['option_name'] );
			}
			return [ 'options', $names ? $wpdb->get_col( "SELECT option_id FROM $wpdb->options WHERE option_name IN (" . $this->strings( $names ) . ')' ) : [], false ];
		}
		$keys = array_map( function ( $row ) use ( $key ) {
			return count( $key ) === 1 ? $row[ $key[0] ] : array_map( function ( $name ) use ( $row ) { return $row[$name]; }, $key );
		}, $rows );
		return [ $table, $keys, strpos( $item, 'orphaned' ) !== false ];
	}

	// "WHERE key IN (…)", for keys made of one or several numbers (WordPress' own tables).
	protected function where_keys( $key, $values ) {
		$list = array_map( function ( $value ) {
			return is_array( $value ) ? '(' . implode( ',', array_map( 'intval', $value ) ) . ')' : (int)$value;
		}, $values );
		$columns = implode( ',', array_map( [ 'Meow_DBCLNR_Rows', 'quote' ], $key ) );
		return ( count( $key ) > 1 ? "($columns)" : $columns ) . ' IN (' . implode( ',', $list ) . ')';
	}

	// Deletes rows of a WordPress table and everything attached to them, once kept, in one
	// transaction. $name is WordPress' name for the table ('posts').
	protected function take( &$batch, $name, $keys, $orphans, $kind ) {
		global $wpdb;
		$before = $batch;
		$done = [];
		$wpdb->query( 'START TRANSACTION' );
		try {
			$this->keep_rows( $batch, $name, $keys, $orphans, $kind, $done );
			do_action( 'dbclnr_undo_kept', $batch );
			$this->save( $batch );
			foreach ( array_reverse( $done ) as list( $table, $where, $count ) ) {
				if ( Meow_DBCLNR_Rows::run( "DELETE FROM `$table` WHERE $where" ) !== $count ) {
					throw new Exception( __( 'The database changed during the cleanup, so it was stopped. Nothing was lost, you can start it again.', 'database-cleaner' ) );
				}
			}
			do_action( 'dbclnr_undo_deleted', $batch );
			Meow_DBCLNR_Rows::run( 'COMMIT' );
		}
		catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			$batch = $before;
			throw $e;
		}
		$this->recount( $done );
	}

	protected function keep_rows( &$batch, $name, $keys, $orphans, $kind, &$done ) {
		global $wpdb;
		if ( !$keys ) { return; }
		$table = $wpdb->$name;
		$key = Meow_DBCLNR_Rows::primary_key( $table );
		$columns = Meow_DBCLNR_Rows::columns( $table );
		$at = array_flip( array_keys( $columns ) );
		$list = implode( ',', array_map( [ 'Meow_DBCLNR_Rows', 'quote' ], $key ) );
		$sizes = $wpdb->get_results( "SELECT $list, " . Meow_DBCLNR_Rows::length_sql( $table ) . " AS size FROM `$table` WHERE " . $this->where_keys( $key, $keys ), ARRAY_N );
		$biggest = Meow_DBCLNR_Rows::max_length();
		$groups = [ [] ]; $total = 0;
		foreach ( $sizes as $row ) {
			$size = (int)array_pop( $row );
			if ( $batch['keeps'] && $size > $biggest ) {
				throw new Exception( sprintf( __( 'A row of %1$s is too big to be kept on this server (%2$s). Nothing was deleted.', 'database-cleaner' ), $table, size_format( $size ) ) );
			}
			if ( $total && $total + $size > self::CHUNK ) { $groups[] = []; $total = 0; }
			$groups[ count( $groups ) - 1 ][] = count( $row ) === 1 ? $row[0] : $row;
			$total += $size;
		}
		foreach ( array_filter( $groups ) as $group ) {
			$rows = Meow_DBCLNR_Rows::read( $table, 'WHERE ' . $this->where_keys( $key, $group ) . ' FOR UPDATE' );
			if ( !$rows ) { continue; }
			$this->keep( $batch, [ 'type' => 'rows', 'name' => $name, 'columns' => $columns, 'rows' => $rows, 'orphans' => $orphans ] );
			$found = array_map( function ( $row ) use ( $key, $at ) {
				$values = array_map( function ( $column ) use ( $row, $at ) { return $row[ $at[$column] ]; }, $key );
				return count( $values ) === 1 ? $values[0] : $values;
			}, $rows );
			$done[] = [ $table, $this->where_keys( $key, $found ), count( $rows ), $name, $columns, $rows ];
			$bytes = array_sum( array_map( function ( $row ) { return array_sum( array_map( function ( $value ) { return strlen( (string)$value ); }, $row ) ); }, $rows ) );
			if ( $name === 'options' ) {
				foreach ( $rows as $row ) {
					if ( in_array( $row[ $at['autoload'] ], [ 'yes', 'on', 'auto', 'auto-on' ], true ) ) {
						$batch['autoload'] += strlen( $row[ $at['option_value'] ] );
					}
				}
			}
			$names = $kind === 'option' ? array_column( $rows, $at['option_name'] ) : [];
			// What comes along with a post isn't counted: "12 revisions", whatever they carry.
			$this->count( $batch, $kind, $kind ? count( $rows ) : 0, $bytes, $names );
			foreach ( $this->children[$name] ?? [] as list( $child, $column, $only ) ) {
				if ( $orphans ) { continue; }
				$child_key = Meow_DBCLNR_Rows::primary_key( $wpdb->$child );
				$child_list = implode( ',', $child_key );
				$ids = $wpdb->get_results( "SELECT $child_list FROM {$wpdb->$child} WHERE `$column` IN (" . implode( ',', array_map( 'intval', $found ) ) . ") $only", ARRAY_N );
				$ids = array_map( function ( $row ) { return count( $row ) === 1 ? $row[0] : $row; }, $ids );
				foreach ( array_chunk( $ids, 2000 ) as $some ) {
					$this->keep_rows( $batch, $child, $some, false, '', $done );
				}
			}
		}
	}

	// The counters WordPress keeps next to the data: posts in a category, comments of a post.
	protected function recount( $sets ) {
		global $wpdb;
		foreach ( $sets as list( , , , $name, $columns, $rows ) ) {
			$at = array_flip( array_keys( $columns ) );
			if ( $name === 'comments' ) {
				$rows = array_filter( $rows, function ( $row ) use ( $at ) { return $row[ $at['comment_approved'] ] === '1'; } );
				foreach ( array_unique( array_column( $rows, $at['comment_post_ID'] ) ) as $post_id ) {
					wp_update_comment_count_now( (int)$post_id );
				}
			}
			if ( $name === 'term_relationships' ) {
				$ids = implode( ',', array_map( 'intval', array_unique( array_column( $rows, $at['term_taxonomy_id'] ) ) ) );
				$taxonomies = [];
				foreach ( $wpdb->get_results( "SELECT term_taxonomy_id, taxonomy FROM $wpdb->term_taxonomy WHERE term_taxonomy_id IN ($ids)" ) as $term ) {
					$taxonomies[$term->taxonomy][] = (int)$term->term_taxonomy_id;
				}
				foreach ( $taxonomies as $taxonomy => $terms ) {
					if ( taxonomy_exists( $taxonomy ) ) { wp_update_term_count_now( $terms, $taxonomy ); }
				}
			}
		}
	}

	/* #endregion */
}

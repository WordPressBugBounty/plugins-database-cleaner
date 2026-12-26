<?php

// Reads and writes rows byte for byte, whatever the charset of the column: emojis in a latin1
// column, serialized data, binary blobs. Text goes back as 0x… literals, which neither MySQL nor
// $wpdb convert or refuse, so what is restored is exactly what was there.
class Meow_DBCLNR_Rows
{
	private static $columns = [];

	// [ name => 'number' | 'date' | 'bit' | 'json' | 'text' ], without the generated columns (they
	// can't be written, MySQL computes them again).
	public static function columns( $table ) {
		global $wpdb;
		if ( !isset( self::$columns[$table] ) ) {
			$columns = [];
			foreach ( $wpdb->get_results( "SHOW COLUMNS FROM `$table`", ARRAY_A ) ?: [] as $column ) {
				$type = strtolower( $column['Type'] );
				if ( preg_match( '/\b(VIRTUAL|STORED|PERSISTENT) GENERATED|^(VIRTUAL|PERSISTENT)$/i', $column['Extra'] ) ) {
					continue;
				}
				$kind = 'text';
				if ( preg_match( '/^(tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double|real)/', $type ) ) { $kind = 'number'; }
				else if ( preg_match( '/^(datetime|date|timestamp|time|year)/', $type ) ) { $kind = 'date'; }
				else if ( strpos( $type, 'bit' ) === 0 ) { $kind = 'bit'; }
				else if ( $type === 'json' ) { $kind = 'json'; }
				$columns[ $column['Field'] ] = $kind;
			}
			if ( !$columns ) {
				throw new Exception( sprintf( __( 'The table %s could not be read.', 'database-cleaner' ), $table ) );
			}
			self::$columns[$table] = $columns;
		}
		return self::$columns[$table];
	}

	public static function quote( $name ) {
		return '`' . str_replace( '`', '``', $name ) . '`';
	}

	public static function forget( $table ) {
		unset( self::$columns[$table] );
	}

	public static function primary_key( $table ) {
		global $wpdb;
		$keys = $wpdb->get_results( "SHOW KEYS FROM `$table` WHERE Key_name = 'PRIMARY'", ARRAY_A ) ?: [];
		usort( $keys, function ( $a, $b ) { return $a['Seq_in_index'] - $b['Seq_in_index']; } );
		return array_column( $keys, 'Column_name' );
	}

	// The bytes a row takes, as an SQL expression.
	public static function length_sql( $table, $alias = '' ) {
		$parts = array_map( function ( $name ) use ( $alias ) {
			return "COALESCE(LENGTH($alias" . self::quote( $name ) . "),0)";
		}, array_keys( self::columns( $table ) ) );
		return implode( '+', $parts );
	}

	// Rows as lists of raw values, in the order of columns().
	public static function read( $table, $tail ) {
		global $wpdb;
		$list = [];
		foreach ( self::columns( $table ) as $name => $kind ) {
			$name = self::quote( $name );
			$list[] = $kind === 'bit' ? "$name+0" : $name;
		}
		// Without this, MySQL converts the text to the charset of the connection.
		$charset = $wpdb->get_var( 'SELECT @@character_set_results' );
		$wpdb->query( 'SET character_set_results = NULL' );
		$rows = $wpdb->get_results( 'SELECT ' . implode( ',', $list ) . " FROM `$table` $tail", ARRAY_N );
		$error = $wpdb->last_error;
		$wpdb->query( $charset ? $wpdb->prepare( 'SET character_set_results = %s', $charset ) : 'SET character_set_results = NULL' );
		if ( $error || !is_array( $rows ) ) {
			throw new Exception( sprintf( __( 'The table %1$s could not be read: %2$s', 'database-cleaner' ), $table, $error ) );
		}
		return $rows;
	}

	public static function literal( $value, $kind ) {
		if ( $value === null ) {
			return 'NULL';
		}
		if ( ( $kind === 'number' || $kind === 'bit' ) && preg_match( '/^-?\d+(\.\d+)?(e[+-]?\d+)?$/i', $value ) ) {
			return $value;
		}
		if ( $kind === 'date' && preg_match( '/^[0-9 :.\-]+$/', $value ) ) {
			return "'$value'";
		}
		if ( $value === '' ) {
			return "''";
		}
		$hex = '0x' . bin2hex( $value );
		return $kind === 'json' ? "CONVERT($hex USING utf8mb4)" : $hex;
	}

	// The biggest row this server can read, keep and put back.
	public static function max_length() {
		global $wpdb;
		$packet = (int)$wpdb->get_var( 'SELECT @@max_allowed_packet' );
		$memory = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		$memory = $memory > 0 ? $memory - memory_get_usage() : PHP_INT_MAX;
		return (int)min( ( $packet - 65536 ) / 2, $memory / 8 );
	}

	// Inserts rows (lists of values matching $columns). $to_table lets a table be filled under
	// another name while its columns are known from the original.
	public static function insert( $table, $columns, $rows ) {
		global $wpdb;
		if ( !$rows ) { return 0; }
		$limit = min( 4 * MB_IN_BYTES, (int)$wpdb->get_var( 'SELECT @@max_allowed_packet' ) * 0.8 );
		$head = "INSERT INTO `$table` (" . implode( ',', array_map( [ __CLASS__, 'quote' ], array_keys( $columns ) ) ) . ') VALUES ';
		$kinds = array_values( $columns );
		$count = 0; $values = []; $size = 0;
		foreach ( $rows as $row ) {
			$literals = [];
			foreach ( $kinds as $k => $kind ) {
				$literals[] = self::literal( $row[$k], $kind );
			}
			$value = '(' . implode( ',', $literals ) . ')';
			if ( $values && $size + strlen( $value ) > $limit ) {
				$count += self::run( $head . implode( ',', $values ) );
				$values = []; $size = 0;
			}
			$values[] = $value;
			$size += strlen( $value ) + 1;
		}
		return $count + self::run( $head . implode( ',', $values ) );
	}

	// A query which must work: $wpdb only returns false when it doesn't.
	public static function run( $sql ) {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$result = $wpdb->query( $sql );
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $quiet );
		if ( $result === false ) {
			throw new Exception( sprintf( __( 'The database refused a change: %s', 'database-cleaner' ), $error ) );
		}
		return $result;
	}
}

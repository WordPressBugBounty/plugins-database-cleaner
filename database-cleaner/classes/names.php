<?php

// Reads the names of the options and of the metadata, without ever holding all of them in memory.
//
// Some plugins make a new name each time: "_edd_recurring_reminder_sent_12_345_6". A shop can have
// 76,000 of these, which is too much for the memory of most servers. When many names only differ by
// their numbers (or by a hash), they are one line: "_edd_recurring_reminder_sent_…_…_…".
class Meow_DBCLNR_Names
{
	const MANY = 100; // From this many, they are one line.
	const MOST = 5000; // Lines for one table. The others are only counted.
	const HOLE = '…';

	const PARTS = '/[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}|(?<![a-z0-9])(?=[a-f]*[0-9])[a-f0-9]{8,}(?![a-z0-9])|[a-f0-9]{24,}|[0-9]+/i';

	public static function fold( $name ) {
		return preg_replace( self::PARTS, self::HOLE, (string)$name );
	}

	// $sql selects: name, rows, bytes, and bytes loaded on every page. Sorted by name, so that the same
	// ones are kept each time. Returns [ lines, how many names are not in them ]. A line which stands
	// for many names has 'many' (how many) and 'sample' (one of them).
	public static function lines( $sql ) {
		$plain = $families = [];
		$held = $more = 0;
		self::each( $sql, function ( $row ) use ( &$plain, &$families, &$held, &$more ) {
			$line = [ 'name' => (string)$row[0], 'bytes' => (int)$row[2], 'rows' => (int)$row[1], 'loaded' => (int)$row[3] ];
			$fold = self::fold( $line['name'] );
			if ( $fold === $line['name'] ) {
				if ( $held < self::MOST ) { $plain[] = $line; $held++; }
				else { $more++; }
				return true;
			}
			if ( !isset( $families[$fold] ) ) {
				if ( count( $families ) >= self::MOST ) { $more++; return true; }
				$families[$fold] = [ 'name' => $fold, 'bytes' => 0, 'rows' => 0, 'loaded' => 0, 'many' => 0, 'sample' => $line['name'], 'members' => [] ];
			}
			$family = &$families[$fold];
			foreach ( [ 'bytes', 'rows', 'loaded' ] as $key ) { $family[$key] += $line[$key]; }
			$family['many']++;
			if ( $family['many'] < self::MANY && $held < self::MOST ) { $family['members'][] = $line; $held++; }
			else if ( $family['many'] === self::MANY ) { $held -= count( $family['members'] ); $family['members'] = []; }
			return true;
		} );
		$lines = $plain;
		foreach ( $families as $family ) {
			$members = $family['members'];
			unset( $family['members'] );
			if ( $family['many'] >= self::MANY ) { $lines[] = $family; continue; }
			$more += $family['many'] - count( $members );
			foreach ( $members as $member ) { $lines[] = $member; }
		}
		return [ $lines, $more ];
	}

	// The real names behind a folded one, $limit at most. $column and $table are ours, never from a request.
	public static function members( $table, $column, $fold, $limit ) {
		global $wpdb;
		$names = [];
		$like = implode( '%', array_map( array( $wpdb, 'esc_like' ), explode( self::HOLE, $fold ) ) );
		self::each( $wpdb->prepare( "SELECT $column FROM `$table` WHERE $column LIKE %s GROUP BY $column ORDER BY $column", $like ), function ( $row ) use ( &$names, $fold, $limit ) {
			// LIKE finds more than what we want: "sent_12_old" for "sent_…".
			if ( $row[0] !== $fold && self::fold( $row[0] ) === $fold ) { $names[] = $row[0]; }
			return count( $names ) < $limit;
		} );
		return $names;
	}

	// Calls it for each row, as a list, until it returns false. One row in memory at a time when the
	// connection is the usual one: other classes can send the query elsewhere, so they do it themselves.
	private static function each( $sql, $callback ) {
		global $wpdb;
		$sql = $wpdb->remove_placeholder_escape( $sql );
		$link = in_array( get_class( $wpdb ), [ 'wpdb', 'QM_DB' ], true ) ? $wpdb->dbh : null;
		$result = $link instanceof mysqli ? self::open( $link, $sql ) : false;
		if ( !$result ) {
			foreach ( $wpdb->get_results( $sql, ARRAY_N ) ?: [] as $row ) {
				if ( !$callback( $row ) ) { return; }
			}
			return;
		}
		try {
			while ( $row = $result->fetch_row() ) {
				if ( !$callback( $row ) ) { break; }
			}
			$error = $link->error;
		}
		finally {
			// The connection can't be used for anything else before this.
			$result->free();
		}
		// Half a list would say that the rest is not there.
		if ( $error ) { throw new Exception( $error ); }
	}

	private static function open( $link, $sql ) {
		try { return $link->query( $sql, MYSQLI_USE_RESULT ); }
		catch ( Throwable $e ) { return false; }
	}
}

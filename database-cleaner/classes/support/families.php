<?php

// Recognizes the names by their beginning: "_yoast_wpseo_title" is Yoast SEO's, whatever comes after.
// The lists hold full names, so a new option of a known plugin was unknown until they were updated.
class Meow_DBCLNR_Support_Families
{
	private $names = [];
	private $starts = [];

	public function __construct( $file ) {
		foreach ( file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
			if ( $line[0] === '#' ) { continue; }
			list( $plugin, $slugs, $list ) = explode( '|', $line );
			$family = [ $plugin, $slugs === '' ? [] : explode( ',', $slugs ) ];
			foreach ( explode( ',', $list ) as $start ) {
				if ( $start[0] === '=' ) { $this->names[ substr( $start, 1 ) ] = $family; }
				else { $this->starts[$start] = $family; }
			}
		}
		foreach ( [ 'table', 'post_type', 'option', 'cron', 'metadata' ] as $kind ) {
			add_filter( "dbclnr_check_support_for_{$kind}", array( $this, 'check' ), 20, 3 );
		}
	}

	private function find( $name ) {
		// A widget's option is "widget_" and the name its plugin chose.
		$name = preg_replace( '/^widget_/', '', ltrim( $name, '_' ) );
		if ( isset( $this->names[$name] ) ) { return $this->names[$name]; }
		for ( $length = strlen( $name ); $length > 1; $length-- ) {
			$start = substr( $name, 0, $length );
			if ( isset( $this->starts[$start] ) ) { return $this->starts[$start]; }
		}
		return null;
	}

	function check( $status, $name, $active_plugins ) {
		if ( $status['status'] === 'ok' ) { return $status; }
		$family = $this->find( $name );
		if ( !$family ) { return $status; }
		$here = array_intersect( $family[1], $active_plugins );
		// The lists say it belongs to a plugin which isn't here. The family only knows better if its
		// own plugin is here ("Neve Pro" and "Neve"), or if the list was a guess.
		if ( $status['status'] === 'warn' && !$here && empty( $status['weak'] ) ) { return $status; }
		list( $plugin, $slugs ) = $family;
		// Without folder: WordPress, or a library or a brand behind many plugins. Never to be cleaned.
		return [ 'status' => $here || !$slugs ? 'ok' : 'warn', 'usedBy' => $plugin, 'slug' => $here ? reset( $here ) : ( $slugs[0] ?? '' ), 'how' => 'family' ];
	}
}

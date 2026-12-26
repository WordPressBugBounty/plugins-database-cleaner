<?php

// Who does each thing of the database belong to, is that plugin still here, and can it go?
//
// It puts together the lists ("Used By"), the names families, and the code of what is installed, and
// gives one of four answers:
//   keep      WordPress or something active uses it.
//   careful   Its plugin is installed but turned off, or something still here reads it.
//   leftover  Its plugin is not on the site anymore.
//   unknown   We don't know, and we say so.
class Meow_DBCLNR_Owners
{
	private $core = null;
	private $support = null;
	private $installed = null;
	private $code = null;
	private $traces = null;
	private $certain = null;
	private $names = [];

	public function __construct( $core, $support ) {
		$this->core = $core;
		$this->support = $support;
	}

	// "ai-engine-pro" and "ai-engine" are the same plugin for the lists.
	static public function short( $slug ) {
		return preg_replace( '/[\-_](pro|premium|free|lite)$/', '', strtolower( $slug ) );
	}

	// Everything which has code on the site: folder => [ name, version, path, active ].
	public function installed() {
		if ( $this->installed !== null ) { return $this->installed; }
		if ( !function_exists( 'get_plugins' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
		$active = (array)get_option( 'active_plugins', [] );
		if ( is_multisite() ) { $active = array_merge( $active, array_keys( (array)get_site_option( 'active_sitewide_plugins', [] ) ) ); }
		$all = [];
		foreach ( get_plugins() as $file => $plugin ) {
			$folder = strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
			$on = in_array( $file, $active, true );
			// Two plugins can live in one folder: the active one speaks for it.
			if ( isset( $all[$folder] ) && !$on ) { continue; }
			$all[$folder] = [ 'name' => $plugin['Name'], 'version' => $plugin['Version'], 'active' => $on,
				'path' => WP_PLUGIN_DIR . '/' . ( strpos( $file, '/' ) ? $folder : $file ), 'type' => 'plugin' ];
		}
		foreach ( get_mu_plugins() as $file => $plugin ) {
			$all[ basename( $file, '.php' ) ] = [ 'name' => $plugin['Name'], 'version' => $plugin['Version'], 'active' => true,
				'path' => WPMU_PLUGIN_DIR . '/' . $file, 'type' => 'plugin' ];
		}
		// Hosts keep theirs in folders, which WordPress doesn't list.
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			$all['mu-plugins'] = [ 'name' => __( 'Must-use plugins', 'database-cleaner' ), 'version' => '', 'active' => true, 'path' => WPMU_PLUGIN_DIR, 'type' => 'plugin' ];
		}
		$used = [ get_option( 'stylesheet' ), get_option( 'template' ) ];
		foreach ( wp_get_themes() as $folder => $theme ) {
			if ( isset( $all[$folder] ) ) { continue; }
			$all[$folder] = [ 'name' => (string)$theme->get( 'Name' ), 'version' => (string)$theme->get( 'Version' ), 'active' => in_array( $folder, $used, true ),
				'path' => $theme->get_stylesheet_directory(), 'type' => 'theme' ];
		}
		return $this->installed = $all;
	}

	public function code() {
		return $this->code = $this->code ?: new Meow_DBCLNR_Code( $this->installed() );
	}

	private function slugs( $only_active ) {
		$slugs = [];
		foreach ( $this->installed() as $folder => $plugin ) {
			if ( $only_active && !$plugin['active'] ) { continue; }
			array_push( $slugs, $folder, self::short( $folder ) );
		}
		return array_values( array_unique( $slugs ) );
	}

	// The folder of a plugin the lists know as $slug, or null when it isn't on the site.
	private function folder_of( $slug ) {
		static $folders = null;
		if ( $folders === null ) {
			$folders = [];
			foreach ( $this->installed() as $folder => $plugin ) {
				foreach ( [ $folder, self::short( $folder ) ] as $key ) {
					if ( !isset( $folders[$key] ) || $plugin['active'] ) { $folders[$key] = $folder; }
				}
			}
		}
		return $folders[$slug] ?? $folders[ self::short( $slug ) ] ?? null;
	}

	// $name: tables without their prefix. Returns [ owner, name, presence, verdict, how, also ].
	public function describe( $kind, $name ) {
		static $active = null, $all = null;
		if ( $active === null ) { $active = $this->slugs( true ); $all = $this->slugs( false ); }
		if ( $kind === 'option' && strpos( $name, 'theme_mods_' ) === 0 ) {
			$theme = substr( $name, 11 );
			$here = $this->installed()[$theme] ?? null;
			return $this->answer( $theme, ucwords( str_replace( [ '-', '_' ], ' ', $theme ) ), !$here ? 'gone' : ( $here['active'] ? 'active' : 'off' ), 'made' );
		}
		// What we save ourselves, like this very list.
		if ( strpos( $name, 'dbclnr_' ) === 0 ) { return $this->answer( basename( DBCLNR_PATH ), 'Database Cleaner', 'active', 'list' ); }
		$check = "get_{$kind}_to_plugin";
		$list = $this->support->$check();
		if ( $kind === 'metadata' ) { $name = $this->support->core_metadata_name( $name ); }

		$claim = $this->support->check_support( $name, $list, $kind, $active );
		if ( ( $claim['usedBy'] ?? '' ) === 'WordPress' ) {
			return $this->answer( 'wordpress', 'WordPress', 'active', 'list' );
		}
		$presence = $claim['status'] === 'ok' ? 'active' : null;
		if ( $claim['status'] === 'warn' ) {
			$there = $this->support->check_support( $name, $list, $kind, $all );
			$presence = $there['status'] === 'ok' ? 'off' : 'gone';
			$claim = $there;
		}
		$readers = $this->code()->found()[$name] ?? [];
		$how = $claim['how'] ?? 'list';

		// A library or a brand behind many plugins, like Freemius: we can't tell which one uses it.
		if ( $presence === 'active' && empty( $claim['slug'] ) && !$readers ) {
			return $this->answer( '', $claim['usedBy'], 'shared', $how );
		}
		// Listed for a plugin which is here.
		if ( $presence === 'active' || $presence === 'off' ) {
			$folder = $this->folder_of( $claim['slug'] ?? '' );
			return $this->answer( $folder ?: ( $claim['slug'] ?? '' ), $claim['usedBy'], $presence, $how );
		}
		// Listed for a plugin which isn't, but code which is here has that name in it. Only the
		// beginning of the name isn't enough: a SEO plugin reads "wpseo_" . something to import it.
		if ( $presence === 'gone' && empty( $claim['weak'] ) ) {
			$readers = array_filter( $readers, function ( $score ) { return $score >= 1; } );
			$reader = $readers ? $this->best( $name, $readers ) : null;
			if ( !$reader || !$this->same_plugin( $reader, $claim ) ) {
				return $this->answer( $claim['slug'] ?? '', $claim['usedBy'], 'gone', $how, $reader ? $this->plugin_name( $reader ) : null );
			}
		}
		if ( $readers ) {
			$folder = $this->best( $name, $readers );
			return $this->answer( $folder, '', $this->installed()[$folder]['active'] ? 'active' : 'off', max( $readers ) < 1 ? 'start' : 'code' );
		}
		if ( $presence === 'gone' ) {
			return $this->answer( $claim['slug'] ?? '', $claim['usedBy'], 'gone', $how );
		}
		if ( $this->made_by_wordpress( $kind, $name ) ) {
			return $this->answer( 'wordpress', 'WordPress', 'active', 'made' );
		}
		$trace = $this->trace( $name );
		if ( $trace ) {
			return $this->answer( $trace[0], $trace[1], 'gone', 'trace' );
		}
		// Code::read() looks for widgets in a special way: here, no code registers this one.
		if ( $kind === 'option' && strpos( $name, 'widget_' ) === 0 ) {
			return $this->answer( 'old-widgets', __( 'Old widgets', 'database-cleaner' ), 'gone', 'widget' );
		}
		return [ 'owner' => null, 'name' => '', 'presence' => null, 'verdict' => 'unknown', 'how' => null, 'also' => null,
			'pro' => !empty( $claim['knownByPro'] ) ];
	}

	// The same for a list of [ kind, name ], tables with their prefix.
	public function describe_all( $things ) {
		$foreign = $this->foreign_prefixes( $things );
		foreach ( $things as &$thing ) {
			if ( $thing['kind'] === 'table' && $this->is_foreign( $thing['name'], $foreign ) ) {
				$thing += [ 'owner' => 'elsewhere', 'presence' => 'shared', 'verdict' => 'careful', 'how' => 'prefix', 'also' => null ];
				continue;
			}
			$thing += $this->describe( $thing['kind'], $this->bare( $thing ) );
		}
		return $things;
	}

	// What the tabs and the AI tools say about each name (tables with their prefix). "Left behind" is
	// only sure once the code of every plugin was read: until then we don't know, and we say it.
	public function infos( $kind, $names ) {
		$infos = [];
		foreach ( $this->describe_all( array_map( function ( $name ) use ( $kind ) { return [ 'kind' => $kind, 'name' => (string)$name ]; }, $names ) ) as $thing ) {
			$info = apply_filters( "dbclnr_check_{$kind}_info", $thing['name'], null );
			if ( $thing['verdict'] === 'leftover' ) {
				$this->certain = $this->certain ?? array_flip( $this->code()->certain() );
				$info['pending'] = !isset( $this->certain[ $this->bare( $thing ) ] );
			}
			$is_pending = !empty( $info['pending'] );
			$info['verdict'] = $is_pending ? 'unknown' : $thing['verdict'];
			$info['presence'] = $is_pending ? null : $thing['presence'];
			$info['also'] = $thing['also'];
			if ( $thing['verdict'] !== 'unknown' ) {
				$info['status'] = $thing['verdict'] === 'keep' ? 'ok' : 'warn';
				$info['usedBy'] = $thing['owner'] === 'elsewhere' ? __( 'Another site in this database', 'database-cleaner' ) : $this->name_of( $thing['owner'] );
				unset( $info['knownByPro'] );
			}
			$infos[] = $info;
		}
		return $infos;
	}

	public function bare( $thing ) {
		global $wpdb;
		$is_mine = $thing['kind'] === 'table' && strpos( $thing['name'], $wpdb->prefix ) === 0;
		return $is_mine ? substr( $thing['name'], strlen( $wpdb->prefix ) ) : $thing['name'];
	}

	// Another WordPress can live in the same database, with a prefix of its own. Its tables look like
	// leftovers from here, and they must never be touched.
	private function foreign_prefixes( $things ) {
		global $wpdb;
		$tables = array_column( array_filter( $things, function ( $thing ) { return $thing['kind'] === 'table'; } ), 'name' );
		$prefixes = [];
		foreach ( $tables as $table ) {
			if ( substr( $table, -7 ) !== 'options' ) { continue; }
			$prefix = substr( $table, 0, -7 );
			if ( $prefix !== $wpdb->prefix && in_array( $prefix . 'posts', $tables, true ) && in_array( $prefix . 'postmeta', $tables, true ) ) { $prefixes[] = $prefix; }
		}
		return $prefixes;
	}

	private function is_foreign( $table, $prefixes ) {
		global $wpdb;
		if ( strpos( $table, $wpdb->prefix ) !== 0 ) { return true; }
		foreach ( $prefixes as $prefix ) {
			if ( strlen( $prefix ) > strlen( $wpdb->prefix ) && strpos( $table, $prefix ) === 0 ) { return true; }
		}
		return false;
	}

	// Names WordPress builds by itself, so no list can hold them.
	private function made_by_wordpress( $kind, $name ) {
		if ( $kind === 'metadata' ) {
			return preg_match( '/^(_oembed_(time_)?[a-f0-9]{32}|edit_.+_per_page|.+_page_.+_per_page|manage.+columnshidden|(closedpostboxes|metaboxhidden|meta-box-order|screen_layout)_.+)$/', $name );
		}
		// The tree of a taxonomy ("category_children"), one per language with some plugins.
		return $kind === 'option' && preg_match( '/_children(_[a-z]{2,3}|_all)?$/', $name );
	}

	// WordPress remembers some of what was on the site: the settings of every theme it had, the plugins
	// with something to do when they are removed, the ones turned off recently. A name which starts
	// like one of them is very likely its own.
	private function trace( $name ) {
		if ( $this->traces === null ) {
			$this->traces = [];
			$files = array_merge( array_keys( (array)get_option( 'uninstall_plugins', [] ) ), array_keys( (array)get_option( 'recently_activated', [] ) ) );
			$folders = array_map( function ( $file ) { return explode( '/', $file )[0]; }, $files );
			foreach ( array_merge( $folders, $this->past_themes() ) as $folder ) {
				$start = str_replace( '-', '_', self::short( basename( $folder, '.php' ) ) );
				if ( strlen( $start ) >= 4 && !$this->folder_of( $folder ) && !preg_match( '/^(theme|widget|plugin|custom|post|page|user|site|admin|default|blog)s?$/', $start ) ) {
					$this->traces[$start] = [ $folder, ucwords( str_replace( [ '-', '_' ], ' ', $folder ) ) ];
				}
			}
			krsort( $this->traces );
		}
		$name = str_replace( '-', '_', strtolower( ltrim( $name, '_' ) ) );
		foreach ( $this->traces as $start => $who ) {
			if ( strpos( $name, $start . '_' ) === 0 ) { return $who; }
		}
		return null;
	}

	private function past_themes() {
		global $wpdb;
		return array_map( function ( $name ) { return substr( $name, 11 ); }, $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE 'theme\\_mods\\_%'" ) );
	}

	// The lists may know a plugin by an older folder, or by the one of its paid version.
	private function same_plugin( $folder, $claim ) {
		$slug = self::short( $claim['slug'] ?? '' );
		$mine = self::short( $folder );
		$name = sanitize_title( $claim['usedBy'] );
		return strlen( $slug ) > 5 && ( strpos( $mine, $slug ) === 0 || strpos( $slug, $mine ) === 0 )
			|| strpos( sanitize_title( $this->plugin_name( $folder ) ), $name ) === 0;
	}

	private function plugin_name( $folder ) {
		return $this->installed()[$folder]['name'] ?? $folder;
	}

	private function answer( $slug, $name, $presence, $how, $also = null ) {
		$folder = $slug ? $this->folder_of( $slug ) : null;
		if ( $folder && $presence !== 'gone' ) { $name = $this->plugin_name( $folder ); }
		$owner = $folder && $presence !== 'gone' ? $folder : ( $slug ? self::short( $slug ) : sanitize_title( $name ) );
		// The lists name one plugin in several ways: the shortest one speaks for all.
		if ( !isset( $this->names[$owner] ) || strlen( $name ) < strlen( $this->names[$owner] ) ) { $this->names[$owner] = $name; }
		$verdict = $presence === 'active' ? 'keep' : ( $presence !== 'gone' || $also ? 'careful' : 'leftover' );
		return [ 'owner' => $owner, 'name' => $name, 'presence' => $presence, 'verdict' => $verdict, 'how' => $how, 'also' => $also ];
	}

	public function name_of( $owner ) {
		return $this->names[$owner] ?? $owner;
	}

	// Several plugins can have the same name in their code. The owner is the one which looks like it:
	// "edd_…" for Easy Digital Downloads, then the one which uses it the most.
	private function best( $name, $readers ) {
		$best = null; $top = -1;
		$name = str_replace( '-', '_', strtolower( ltrim( $name, '_' ) ) );
		foreach ( $readers as $folder => $score ) {
			$slug = str_replace( '-', '_', self::short( $folder ) );
			for ( $same = 0; $same < min( strlen( $slug ), strlen( $name ) ) && $slug[$same] === $name[$same]; $same++ );
			$initials = implode( '', array_map( function ( $word ) { return substr( $word, 0, 1 ); }, explode( '_', $slug ) ) );
			if ( strlen( $initials ) > 1 && strpos( $name, $initials . '_' ) === 0 ) { $same = max( $same, 6 ); }
			$total = ( $same >= 4 ? $same * 100 : 0 ) + $score;
			if ( $total > $top ) { $top = $total; $best = $folder; }
		}
		return $best;
	}
}

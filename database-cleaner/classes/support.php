<?php

class Meow_DBCLNR_Support
{
  public $core = null;
	public $admin = null;
	public $is_rest = false;
	public $is_cli = false;
	public $site_url = null;
  public $prefix = "";
  public $active_plugins = null;

  static public $core_tables = [ 'postmeta', 'posts',
    'terms', 'termmeta', 'term_relationships', 'term_taxonomy',
    'usermeta', 'users', 'commentmeta', 'comments', 'links', 'options' ];
  static public $core_post_types = [ 'attachment', 'page', 'post', 'revision', 'custom_css',
    'nav_menu_item', 'oembed_cache', 'wp_block', 'customize_changeset', 'wp_global_styles' ];

  private $support_loaded = false;
  private $table_to_plugin = null;
  private $post_type_to_plugin = null;
  private $option_to_plugin = null;
  private $cron_to_plugin = null;
  private $metadata_to_plugin = null;

	public function __construct( $core ) {
    $this->core = $core;
    add_filter( 'dbclnr_check_table_info', array( $this, 'check_table_info' ), 10, 1 );
		add_filter( 'dbclnr_check_post_type_info', array( $this, 'check_post_type_info' ), 10, 1 );
		add_filter( 'dbclnr_check_option_info', array( $this, 'check_option_info' ), 10, 1 );
		add_filter( 'dbclnr_check_cron_info', array( $this, 'check_cron_info' ), 10, 1 );
		add_filter( 'dbclnr_check_metadata_info', array( $this, 'check_metadata_info' ), 10, 1 );
	}

  function load_support_db() {
    if ( !$this->support_loaded ) {
      $this->support_loaded = new Meow_DBCLNR_Support_Core();
      do_action( 'dbclnr_support_db_loaded' );
    }
  }

  function get_table_to_plugin() {
    if ( $this->table_to_plugin === null ) {
      $this->load_support_db();
      $this->table_to_plugin = apply_filters( 'dbclnr_table_to_plugin', [] );
    }
    return $this->table_to_plugin;
  }

  function get_post_type_to_plugin() {
    if ( $this->post_type_to_plugin === null ) {
      $this->load_support_db();
      $this->post_type_to_plugin = apply_filters( 'dbclnr_post_type_to_plugin', [] );
    }
    return $this->post_type_to_plugin;
  }

  function get_option_to_plugin() {
    if ( $this->option_to_plugin === null ) {
      $this->load_support_db();
      $this->option_to_plugin = apply_filters( 'dbclnr_option_to_plugin', [] );
    }
    return $this->option_to_plugin;
  }

  function get_cron_to_plugin() {
    if ( $this->cron_to_plugin === null ) {
      $this->load_support_db();
      $this->cron_to_plugin = apply_filters( 'dbclnr_cron_to_plugin', [] );
    }
    return $this->cron_to_plugin;
  }

  function get_metadata_to_plugin() {
    if ( $this->metadata_to_plugin === null ) {
      $this->load_support_db();
      $this->metadata_to_plugin = apply_filters( 'dbclnr_metadata_to_plugin', [] );
    }
    return $this->metadata_to_plugin;
  }

  function get_active_plugins_list() {

    if ( $this->active_plugins === null ) {
      $this->active_plugins = wp_get_active_and_valid_plugins();
      if ( is_multisite() ) {
        $this->active_plugins = array_merge( $this->active_plugins, wp_get_active_network_plugins() );
      }

      foreach ( $this->active_plugins as &$plugin ) {
        $name   = explode( '/', plugin_basename( $plugin ) )[0];
        $plugin = preg_replace( '/\-pro$/', '', $name );
      }
      unset( $plugin );

      $themes = wp_get_themes();
      foreach ( $themes as $path => $data ) {
        $dir = explode( '/', $path );
        $this->active_plugins[] = $dir[0];
      }
    }
    
    return $this->active_plugins;
  }

  // $active_plugins: which plugins count as here. Owners also asks with the ones which are turned off.
  function check_support( $item_name, $support_table, $kind = 'table', $active_plugins = null ) {
    $active_plugins = $active_plugins === null ? $this->get_active_plugins_list() : $active_plugins;
    $status = [ 'status' => 'n/a', 'usedBy' => "" ];
    $hasFound = false;
    if ( key_exists( $item_name, $support_table ) ) {
      $plugins = $support_table[$item_name];
      if ( $plugins === 'WP' ) {
        $status = [ 'status' => 'ok', 'usedBy' => "WordPress" ];
        $hasFound = true;
      }
      else {
        $main_plugin = null;
        $hasFound = false;
        foreach ( $plugins as $plugin ) {
          if ( $hasFound ) {
            // I don't like this double break! Maybe we could make this more beautiful (in terms of coding).
            break;
          }
          $main_plugin = ( empty( $main_plugin ) || isset( $plugin['native']) ) ? $plugin : $main_plugin;
          if ( is_array( $plugin ) ) {
            foreach ( $plugin['slugs'] as $slug ) {
              if ( $slug === '*' || in_array( $slug, $active_plugins ) ) {
                $status = [
                  'status' => 'ok', 
                  'usedBy' => $plugin['plugin'],
                  'slug' => $slug === '*' ? '' : $slug,
                  'custom' => isset( $plugin['custom'] ) ? $plugin['custom'] : null
                ];
                $hasFound = true;
                break;
              }
            }
          }
          else {
            error_log( 'Database Cleaner: Plugin support was badly set up (' . $plugin . ')' );
          }
        }
      }
      if ( !$hasFound ) {
        $status = [ 
          'status' => 'warn',
          'usedBy' => $main_plugin['plugin'],
          'slug' => isset( $main_plugin['slugs'][0] ) ? $main_plugin['slugs'][0] : '',
          // Found by a script in the code of that plugin, which may only read it.
          'weak' => !empty( $main_plugin['auto'] ),
          'custom' => isset( $main_plugin['custom'] ) ? $main_plugin['custom'] : null
        ];
      }
    }

    // if ( $item_name === 'edd_sl_4a863a79162200176337a215508377b7' ) {
    //   error_log( "Let's look into item : " . $item_name );
    // }


    // If custom, should be returned right away
    if ( isset( $status['custom'] ) && $status['custom'] ) {
      return $status;
    }

    // If not found, let's look a bit more
    if ( !$hasFound ) {
      $status = apply_filters( "dbclnr_check_support_for_{$kind}", $status, $item_name, $active_plugins );
    }

    // Still unknown: tell the user if the Pro database recognizes it. This is only a hint,
    // the name of the plugin is not in this version.
    if ( $status['status'] === 'n/a' && $this->is_known_by_pro( $kind, $item_name ) ) {
      $status['knownByPro'] = true;
    }

    return $status;
  }

  // pro_index.bin holds the first 4 bytes of md5("kind|name") for every item the Pro database
  // recognizes, sorted (built by extractor/index.js). No plugin name, no item name. A 4-byte
  // hash can collide: about 1 unknown item in 60,000 gets the hint by mistake.
  // Prefix rules (like "edd_sl_...") are hashed as "kind^|prefix", and a prefix always ends
  // with "_", "." or "-".
  function is_known_by_pro( $kind, $item_name ) {
    static $index = null, $off = null;
    // Asked once: get_option() costs 5 queries (the options hold the sizes of the tables), and this
    // runs for every item nobody recognizes, thousands of times on an old site.
    if ( $off === null ) {
      $off = apply_filters( DBCLNR_PREFIX . '_meowapps_is_registered', false, DBCLNR_PREFIX )
        || $this->core->get_option( 'hide_pro_hints' );
    }
    if ( $off ) {
      return false;
    }
    if ( $index === null ) {
      $file = dirname( __FILE__ ) . '/support/pro_index.bin';
      $index = file_exists( $file ) ? (string) file_get_contents( $file ) : '';
    }
    $keys = [ $kind . '|' . $item_name ];
    if ( preg_match_all( '/[_.\-]/', $item_name, $matches, PREG_OFFSET_CAPTURE ) ) {
      foreach ( array_slice( $matches[0], 0, 8 ) as $match ) {
        $keys[] = $kind . '^|' . substr( $item_name, 0, $match[1] + 1 );
      }
    }
    foreach ( $keys as $key ) {
      $hash = substr( md5( $key, true ), 0, 4 );
      $low = 0;
      $high = intdiv( strlen( $index ), 4 ) - 1;
      while ( $low <= $high ) {
        $mid = ( $low + $high ) >> 1;
        $cmp = strcmp( substr( $index, $mid * 4, 4 ), $hash );
        if ( $cmp === 0 ) { return true; }
        if ( $cmp < 0 ) { $low = $mid + 1; } else { $high = $mid - 1; }
      }
    }
    return false;
  }

  function check_table_info( $table_name )
	{
    // Remove the prefix (to original the real table name)
    if ( strpos( $table_name, $this->core->prefix ) === 0 ) {
      $table_name = substr( $table_name, strlen( $this->core->prefix ) );
    }
    return $this->check_support( $table_name, $this->get_table_to_plugin(), 'table' );
	}

	function check_post_type_info( $post_type ) {
    return $this->check_support( $post_type, $this->get_post_type_to_plugin(), 'post_type' );
	}

  function check_option_info( $option ) {
    return $this->check_support( $option, $this->get_option_to_plugin(), 'option' );
	}

  function check_cron_info( $cron ) {
    return $this->check_support( $cron, $this->get_cron_to_plugin(), 'cron' );
	}

  function check_metadata_info( $metadata_key ) {
    return $this->check_support( $this->core_metadata_name( $metadata_key ), $this->get_metadata_to_plugin(), 'metadata' );
	}

  // The roles and a few settings of the users are saved under the prefix of the tables, for each site
  // of a network. Our list only has "wp_capabilities", and without "abc_capabilities" nobody has a role.
  function core_metadata_name( $key ) {
    global $wpdb;
    $name = preg_replace( '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '(\d+_)?/', 'wp_', $key );
    $list = $this->get_metadata_to_plugin();
    return isset( $list[$name] ) && $list[$name] === 'WP' ? $name : $key;
  }
}
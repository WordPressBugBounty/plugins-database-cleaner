<?php

if ( !defined( 'WP_UNINSTALL_PLUGIN' ) ) {
  die;
}

function dbclnr_remove_databse( ) {
    global $wpdb;

    $table_1 = $wpdb->prefix . 'dbclnr_fake_table';

    $sql = "DROP TABLE IF EXISTS $table_1";
    $wpdb->query( $sql );
}


function dbclnr_remove_crons( ) {
    foreach ( [ 'dbclnr_cron_tasks', 'dbclnr_cron_analytics', 'dbclnr_cron_sweeper' ] as $hook ) {
        wp_clear_scheduled_hook( $hook );
    }
}


function dbclnr_remove_options( ) {

    global $wpdb;
    $options = $wpdb->get_results( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE 'dbclnr_%'" );
    foreach ( $options as $option ) {
        delete_option( $option->option_name );
    }
}



// Free and Pro share their options, and what was cleaned but can still come back. Removing one of
// them after moving to the other must not take these away.
function dbclnr_other_edition_is_here() {
    foreach ( array_keys( get_plugins() ) as $file ) {
        if ( $file !== WP_UNINSTALL_PLUGIN && in_array( basename( $file ), [ 'database-cleaner.php', 'database-cleaner-pro.php' ], true ) ) {
            return true;
        }
    }
    return false;
}

function dbclnr_uninstall_site( $other_edition ) {
    // What was kept to be undone. Before the options: the name of its folder is one of them. And even
    // if the other edition stays, since it could neither bring it back nor delete it.
    if ( class_exists( 'MeowPro_DBCLNR_Vault' ) ) {
        MeowPro_DBCLNR_Vault::destroy();
    }
    if ( $other_edition ) {
        return;
    }
    dbclnr_remove_options();
    dbclnr_remove_crons();
    dbclnr_remove_databse();
}

function dbclnr_uninstall() {
    if ( !class_exists( 'MeowPro_DBCLNR_Vault' ) && file_exists( __DIR__ . '/premium/vault.php' ) ) {
        require_once __DIR__ . '/premium/vault.php';
    }
    $other_edition = dbclnr_other_edition_is_here();
    if ( !is_multisite() ) {
        dbclnr_uninstall_site( $other_edition );
        return;
    }
    // Each site of a network has its own options, jobs and kept files.
    foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site ) {
        switch_to_blog( $site );
        dbclnr_uninstall_site( $other_edition );
        restore_current_blog();
    }
}


dbclnr_uninstall();

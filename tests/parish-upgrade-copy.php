<?php
/** Stage the new slug after seeding the old installation in disposable WordPress. */
require_once '/wordpress/wp-load.php';
if ( '0.1.5' !== GKPC_VERSION || '0.1.10' !== GKPSCH_VERSION || ! is_dir( '/next-parish/schedule' ) ) { throw new RuntimeException( 'Mount the two old ZIPs and the new Parish package for this fixture.' ); }
require __DIR__ . '/parish-merge-seed.php';
$source = '/next-parish';
$destination = '/wordpress/wp-content/plugins/georg-kloster-parish';
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $source, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $file ) {
    $relative = substr( $file->getPathname(), strlen( $source ) );
    $target = $destination . $relative;
    if ( $file->isDir() ) { wp_mkdir_p( $target ); }
    elseif ( ! copy( $file->getPathname(), $target ) ) { throw new RuntimeException( 'Could not copy a fixture package file.' ); }
}
// Model the handover at the next request, after the old PHP classes have unloaded.
$active = array_values( array_diff( get_option( 'active_plugins' ), array( plugin_basename( GKPC_FILE ) ) ) );
$active[] = 'georg-kloster-parish/georg-kloster-parish.php';
update_option( 'active_plugins', $active );

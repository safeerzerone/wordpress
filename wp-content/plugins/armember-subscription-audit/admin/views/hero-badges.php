<?php
/**
 * Overall status per membership in the member header (also re-rendered after AJAX actions).
 *
 * @var array $rows
 * @var array $p2
 *
 * @package ARMSA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ARMSA\Status;
?>
<?php foreach ( $rows as $r ) :
	$pd  = $p2[ $r['plan_id'] ];
	$sst = $pd['stored'] ? $pd['stored']['sync_status'] : Status::SYNC_NONE;
	$ov  = $pd['a'] ? Status::effective_overall( $pd['a']['overall']['status'], $sst ) : Status::OV_NOT_ASSESSED;
	?>
	<div class="armsa-hero-plan"><span class="armsa-hero-plan-n"><?php echo esc_html( $r['plan_name'] ); ?></span>
		<span class="armsa-p2 armsa-p2-<?php echo esc_attr( $ov ); ?>"><?php echo esc_html( Status::label( 'overall', $ov ) ); ?></span></div>
<?php endforeach; ?>

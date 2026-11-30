<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'ARM_Reset_Data' ) ) {

    class ARM_Reset_Data {

        function __construct() {
            add_filter( 'arm_reset_data_module_notes', array( $this, 'arm_reset_data_module_notes' ), 10, 2 );
            add_filter( 'arm_reset_data_module_tables', array( $this, 'arm_reset_data_module_tables' ), 10, 2 );
            add_filter( 'arm_reset_data_member_meta_keys', array( $this, 'arm_reset_data_member_meta_keys' ), 10, 1 );
            add_action( 'arm_reset_data_after_members_batch', array( $this, 'arm_reset_data_after_members_batch' ), 10, 2 );
            add_action( 'arm_reset_data_after_module', array( $this, 'arm_reset_data_after_module' ), 10, 2 );
        }

        function arm_reset_data_module_notes( $arm_rd_notes, $arm_rd_module ) {
            if ( 'transactions' === $arm_rd_module ) {
                $arm_rd_notes[] = __( 'Coupon used counts reset to 0.', 'ARMember' );
            }
            return $arm_rd_notes;
        }

        function arm_reset_data_module_tables( $arm_rd_tables, $arm_rd_module ) {
            global $ARMember;
            if ( 'transactions' === $arm_rd_module ) {
                $arm_rd_tables[] = $ARMember->tbl_arm_bank_transfer_log;
            }
            return $arm_rd_tables;
        }

        function arm_reset_data_member_meta_keys( $arm_rd_meta_keys ) {
            $arm_rd_meta_keys['exact'] = array_merge( (array) $arm_rd_meta_keys['exact'], array( 'arm_user_post_ids', 'arm_achievements' ) );
            $arm_rd_meta_keys['like']  = array_merge( (array) $arm_rd_meta_keys['like'], array( 'arm_next_due_payment_', 'arm_used_invite_coupon_', 'arm_total_user_require_' ) );
            return $arm_rd_meta_keys;
        }

        function arm_reset_data_after_members_batch( $arm_rd_user_ids, $arm_rd_member_action ) {
            global $wpdb, $ARMember;
            if ( empty( $arm_rd_user_ids ) ) {
                return;
            }
            $arm_rd_user_ids     = array_map( 'intval', (array) $arm_rd_user_ids );
            $arm_rd_placeholders = implode( ',', array_fill( 0, count( $arm_rd_user_ids ), '%d' ) );
            $wpdb->query( $wpdb->prepare( "DELETE FROM `{$ARMember->tbl_arm_dripped_contents}` WHERE arm_user_id IN ({$arm_rd_placeholders})", $arm_rd_user_ids ) ); //phpcs:ignore --Reason $ARMember->tbl_arm_dripped_contents is a table name
        }

        function arm_reset_data_after_module( $arm_rd_module, $arm_rd_request ) {
            global $wpdb, $ARMember;
            if ( 'transactions' === $arm_rd_module ) {
                $wpdb->query( "UPDATE `{$ARMember->tbl_arm_coupons}` SET arm_coupon_used = 0" ); //phpcs:ignore --Reason $ARMember->tbl_arm_coupons is a table name
            }
        }
    }
}

global $arm_reset_data_pro;
$arm_reset_data_pro = new ARM_Reset_Data();

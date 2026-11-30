<?php 

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'ARM_ai_abilities' ) ) {

	class ARM_ai_abilities extends ARM_ai_abilities_base_Lite {

		/**
		 * Ability categories (armember-read / -write / -delete) are registered by ARMember Lite,
		 * which Pro always requires, so Pro only registers its own abilities.
		 */
		public static function arm_register_abilities() {
			add_action( 'wp_abilities_api_init', array( __CLASS__, 'arm_register_abilities_callback' ) );

			if ( did_action( 'wp_abilities_api_init' ) && function_exists( 'wp_register_ability' ) ) {
				self::arm_register_abilities_callback();
			}
		}

		public static function arm_register_abilities_callback() {
			if ( ! function_exists( 'wp_register_ability' ) ) {
				return;
			}

			$arm_paid_post_payment_properties = array(
				'log_id'                 => array( 'type' => 'integer' ),
				'invoice_id'             => array( 'type' => 'string' ),
				'post_id'                => array( 'type' => 'integer' ),
				'post_name'              => array( 'type' => 'string' ),
				'gateway'                => array( 'type' => 'string' ),
				'transaction_id'         => array( 'type' => 'string' ),
				'amount'                 => array( 'type' => 'string' ),
				'coupon_code'            => array( 'type' => 'string' ),
				'coupon_discount'        => array( 'type' => 'string' ),
				'tax_percentage'         => array( 'type' => 'string' ),
				'tax_amount'             => array( 'type' => 'string' ),
				'status'                 => array( 'type' => 'string' ),
				'status_label'           => array( 'type' => 'string' ),
				'payment_type'           => array( 'type' => 'string' ),
				'payment_date'           => array( 'type' => 'string' ),
			);

			wp_register_ability(
				'armember/get-my-paid-posts',
				array(
					'label'               => __( 'Get My Paid Posts', 'ARMember' ),
					'description'         => __( 'Retrieve the paid posts of the logged-in member with start dates, expiration dates, next renewal date and cancellation status.', 'ARMember' ),
					'category'            => 'armember-read',
					'execute_callback'    => array( __CLASS__, 'arm_ability_get_my_paid_post' ),
					'permission_callback' => array( __CLASS__, 'arm_verify_logged_in_permission' ),
					'input_schema'        => self::arm_default_pagination_input_schema( 'paid posts' ),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array_merge(
							array(
								'total_plans' => array( 'type' => 'integer' ),
								'memberships' => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'plan_id'      => array( 'type' => 'integer' ),
											'plan_name'    => array( 'type' => 'string' ),
											'start_date'   => array( 'type' => 'string' ),
											'expire_date'  => array( 'type' => 'string' ),
											'next_date'    => array( 'type' => 'string' ),
											'is_cancelled' => array( 'type' => 'boolean' ),
											'is_recurring' => array( 'type' => 'boolean' ),
											'payment_mode' => array( 'type' => 'string' ),
											'status'       => array( 'type' => 'string' ),
										),
									),
								),
							),
							self::arm_pagination_output_schema_properties()
						),
					),
					'meta'                => array(
						'public'       => true,
						'show_in_rest' => true,
						'mcp'          => array(
							'public' => true,
							'type'   => 'tool',
						),
						'annotations'  => array(
							'readonly'    => true,
							'destructive' => false,
							'idempotent'  => true,
						),
					),
				)
			);

			wp_register_ability(
				'armember/get-my-paid-post-payment-history',
				array(
					'label'               => __( 'Get My Paid post Payment History', 'ARMember' ),
					'description'         => __( 'Retrieve all paid post payment transactions, invoices, amounts paid, and payment receipts for the logged-in member.', 'ARMember' ),
					'category'            => 'armember-read',
					'execute_callback'    => array( __CLASS__, 'arm_ability_get_my_paid_post_payment_history' ),
					'permission_callback' => array( __CLASS__, 'arm_verify_logged_in_permission' ),
					'input_schema'        => self::arm_default_pagination_input_schema( 'payments' ),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array_merge(
							array(
								'items' => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => $arm_paid_post_payment_properties,
									),
								),
							),
							self::arm_pagination_output_schema_properties()
						),
						'required'   => array( 'items', 'total' ),
					),
					'meta'                => array(
						'public'       => true,
						'show_in_rest' => true,
						'mcp'          => array(
							'public' => true,
							'type'   => 'tool',
						),
						'annotations'  => array(
							'readonly'    => true,
							'destructive' => false,
							'idempotent'  => true,
						),
					),
				)
			);

			wp_register_ability(
				'armember/list-paid-post-transactions',
				array(
					'label'               => __( 'List Paid Post Transactions', 'ARMember' ),
					'description'         => __( 'List paid post payment transactions of one member by user ID (requires Manage Transactions or Manage Paid Posts access).', 'ARMember' ),
					'category'            => 'armember-read',
					'execute_callback'    => array( __CLASS__, 'arm_ability_list_paid_post_transactions' ),
					'permission_callback' => array( __CLASS__, 'arm_verify_paid_post_transactions_permission' ),
					'input_schema'        => array(
						'type'                 => 'object',
						'default'              => array(
							'page'     => 1,
							'per_page' => 10,
							'user_id'  => 0,
							'plan_id'  => 0,
							'status'   => 'all',
							'gateway'  => '',
						),
						'properties'           => array(
							'page'     => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'default'     => 1,
								'description' => __( 'Page number for pagination', 'ARMember' ),
							),
							'per_page' => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'maximum'     => 100,
								'default'     => 10,
								'description' => __( 'Number of transactions per page', 'ARMember' ),
							),
							'user_id'  => array(
								'type'        => 'integer',
								'minimum'     => 0,
								'default'     => 0,
								'description' => __( 'Filter by member user ID (0 for all)', 'ARMember' ),
							),
							'plan_id'  => array(
								'type'        => 'integer',
								'minimum'     => 0,
								'default'     => 0,
								'description' => __( 'Filter by Paid post plan ID (0 for all)', 'ARMember' ),
							),
							'status'   => array(
								'type'        => 'string',
								'enum'        => array( 'all', 'success', 'pending', 'canceled', 'failed', 'expired' ),
								'default'     => 'all',
								'description' => __( 'Filter by transaction status', 'ARMember' ),
							),
							'gateway'  => array(
								'type'        => 'string',
								'default'     => '',
								'maxLength'   => 50,
								'description' => __( 'Filter by payment gateway key, e.g. paypal, stripe, bank_transfer', 'ARMember' ),
							),
						),
						'additionalProperties' => false,
					),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array_merge(
							array(
								'user_id' => array( 'type' => 'integer' ),
								'items'   => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => $arm_paid_post_payment_properties,
									),
								),
							),
							self::arm_pagination_output_schema_properties()
						),
						'required'   => array( 'items', 'total' ),
					),
					'meta'                => array(
						'public'       => true,
						'show_in_rest' => true,
						'mcp'          => array(
							'public' => true,
							'type'   => 'tool',
						),
						'annotations'  => array(
							'readonly'    => true,
							'destructive' => false,
							'idempotent'  => true,
						),
					),
				)
			);

			wp_register_ability(
				'armember/check-coupon-code',
				array(
					'label'               => __( 'Check Coupon Code', 'ARMember' ),
					'description'         => __( 'Check whether a coupon code is valid for a plan and get the discounted amount (requires Manage Coupons access). Does not redeem the coupon.', 'ARMember' ),
					'category'            => 'armember-read',
					'execute_callback'    => array( __CLASS__, 'arm_ability_check_coupon_code' ),
					'permission_callback' => array( __CLASS__, 'arm_verify_manage_coupons_permission' ),
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => array(
							'coupon_code' => array(
								'type'        => 'string',
								'minLength'   => 1,
								'maxLength'   => 100,
								'description' => __( 'Coupon code to check', 'ARMember' ),
							),
							'plan_id'     => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => __( 'Plan ID the coupon should be applied to', 'ARMember' ),
							),
						),
						'required'             => array( 'coupon_code', 'plan_id' ),
						'additionalProperties' => false,
					),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array(
							'valid'                            => array( 'type' => 'boolean' ),
							'message'                          => array( 'type' => 'string' ),
							'coupon_amt'                       => array( 'type' => 'number' ),
							'total_amt'                        => array( 'type' => 'number' ),
							'discount_type'                    => array( 'type' => 'string' ),
							'discount'                         => array( 'type' => 'number' ),
							'arm_coupon_on_each_subscriptions' => array( 'type' => 'integer' ),
						),
						'required'   => array( 'valid', 'coupon_amt', 'total_amt', 'discount_type', 'discount' ),
					),
					'meta'                => array(
						'public'       => true,
						'show_in_rest' => true,
						'mcp'          => array(
							'public' => true,
							'type'   => 'tool',
						),
						'annotations'  => array(
							'readonly'    => true,
							'destructive' => false,
							'idempotent'  => true,
						),
					),
				)
			);

		}

		/**
		 * Map one row of ARM_subscription_plans::arm_member_payments() to the ability output.
		 */
		protected static function arm_prepare_paid_post_payment_item( $row ) {
			return array(
				'log_id'          => (int) ( $row['arm_log_id'] ?? 0 ),
				'invoice_id'      => (string) ( $row['arm_invoice_id'] ?? '' ),
				'post_id'         => (int) ( $row['arm_plan_id'] ?? 0 ),
				'post_name'       => wp_strip_all_tags( wp_unslash( (string) ( $row['arm_plan'] ?? '' ) ) ),
				'gateway'         => wp_strip_all_tags( (string) ( $row['arm_payment_gateway'] ?? '' ) ),
				'transaction_id'  => wp_strip_all_tags( (string) ( $row['arm_transaction_id'] ?? '' ) ),
				'amount'          => wp_strip_all_tags( (string) ( $row['arm_paid_amount'] ?? '' ) ),
				'coupon_code'     => wp_unslash( (string) ( $row['arm_coupon_code'] ?? '' ) ),
				'coupon_discount' => (string) ( $row['arm_coupon_discount'] ?? '' ),
				'tax_percentage'  => (string) ( $row['arm_tax_percentage'] ?? '' ),
				'tax_amount'      => wp_strip_all_tags( (string) ( $row['arm_tax_amount'] ?? '' ) ),
				'status'          => self::arm_normalize_transaction_status( $row['arm_payment_status'] ?? '' ),
				'status_label'    => trim( wp_strip_all_tags( (string) ( $row['arm_payment_status_text'] ?? '' ) ) ),
				'payment_type'    => (string) ( $row['arm_payment_type'] ?? '' ),
				'payment_date'    => wp_strip_all_tags( (string) ( $row['arm_payment_date'] ?? '' ) ),
			);
		}
		protected static function arm_prepare_paid_post_transactions( $row, $all_plan_names = array() ) {
			// $all_plan_names comes from self::arm_get_plan_names() (already unslashed), loaded once per page.
			$row['arm_plan'] = $all_plan_names[ $row['arm_plan_id'] ] ?? '';
			$row['arm_payment_status_text'] = self::arm_get_transaction_status_label($row['arm_transaction_status']);
			return array(
				'log_id'          => (int) ( $row['arm_log_id'] ?? 0 ),
				'invoice_id'      => (string) ( $row['arm_invoice_id'] ?? '' ),
				'post_id'         => (int) ( $row['arm_plan_id'] ?? 0 ),
				'post_name'       => wp_strip_all_tags( (string) ( $row['arm_plan'] ?? '' ) ),
				'gateway'         => wp_strip_all_tags( (string) ( $row['arm_payment_gateway'] ?? '' ) ),
				'transaction_id'  => wp_strip_all_tags( (string) ( $row['arm_transaction_id'] ?? '' ) ),
				'amount'          => wp_strip_all_tags( (string) ( $row['arm_amount'] ?? '' ) ),
				'coupon_code'     => wp_unslash( (string) ( $row['arm_coupon_code'] ?? '' ) ),
				'coupon_discount' => (string) ( $row['arm_coupon_discount'] ?? '' ),
				'tax_percentage'  => (string) ( $row['arm_tax_percentage'] ?? '' ),
				'tax_amount'      => wp_strip_all_tags( (string) ( $row['arm_tax_amount'] ?? '' ) ),
				'status'          => self::arm_normalize_transaction_status( $row['arm_transaction_status'] ?? '' ),
				'status_label'    => trim( wp_strip_all_tags( (string) ( $row['arm_payment_status_text'] ?? '' ) ) ),
				'payment_type'    => (string) ( $row['arm_payment_type'] ?? '' ),
				'payment_date'    => wp_strip_all_tags( (string) ( $row['arm_payment_date'] ?? '' ) ),
			);
		}

		public static function arm_ability_get_my_paid_post( $input = array() ) {
			global $arm_subscription_plans;

			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'arm_unauthorized', __( 'You must be logged in to view your paid posts.', 'ARMember' ), array( 'status' => 403 ) );
			}

			$user_id = get_current_user_id();

			$arm_page    = ! empty( $input['page'] ) ? max( 1, absint( $input['page'] ) ) : 1;
			$arm_perpage = ! empty( $input['per_page'] ) ? min( 100, max( 1, absint( $input['per_page'] ) ) ) : 10;

			$is_paid_post = 1;
			$memberships  = array();
			$result       = $arm_subscription_plans->arm_member_memberships( $user_id, $is_paid_post, $arm_page, $arm_perpage );
			$rows         = ( ! empty( $result['memberships'] ) && is_array( $result['memberships'] ) ) ? $result['memberships'] : array();
			$total        = isset( $result['total'] ) ? (int) $result['total'] : count( $rows );

			foreach ( $rows as $pid ) {
				$plan_obj     = new ARM_Plan( $pid['plan_id'] );
				// arm_member_memberships() already returns date_i18n() formatted strings, so they are passed through as-is.
				$is_cancelled = ( ! empty( $pid['is_plan_cancelled'] ) && 'no' !== $pid['is_plan_cancelled'] );
				$memberships[] = array(
					'plan_id'      => (int) $pid['plan_id'],
					'plan_name'    => wp_strip_all_tags( (string) ( $pid['name'] ?? '' ) ),
					'start_date'   => wp_strip_all_tags( (string) ( $pid['start_date'] ?? '' ) ),
					'expire_date'  => wp_strip_all_tags( (string) ( $pid['end_date'] ?? '' ) ),
					'next_date'    => ! empty( $pid['renew_date'] ) ? wp_strip_all_tags( (string) $pid['renew_date'] ) : '-',
					'is_cancelled' => $is_cancelled,
					'is_recurring' => (bool) ( method_exists( $plan_obj, 'is_recurring' ) ? $plan_obj->is_recurring() : false ),
					'payment_mode' => (string) ( ! empty( $pid['user_payment_mode'] ) ? $pid['user_payment_mode'] : __( 'Manual subscription', 'ARMember' ) ),
					'status'       => $is_cancelled ? __( 'Cancelled', 'ARMember' ) : __( 'Active', 'ARMember' ),
				);
			}

			return array_merge(
				array(
					'total_plans' => $total,
					'memberships' => $memberships,
				),
				self::arm_build_pagination_data( $total, $arm_page, $arm_perpage )
			);
		}

		public static function arm_ability_get_my_paid_post_payment_history( $input = array() ) {
			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'arm_unauthorized', __( 'You must be logged in to view your payment history.', 'ARMember' ), array( 'status' => 403 ) );
			}

			$arm_page    = ! empty( $input['page'] ) ? max( 1, absint( $input['page'] ) ) : 1;
			$arm_perpage = ! empty( $input['per_page'] ) ? min( 100, max( 1, absint( $input['per_page'] ) ) ) : 10;

			return self::arm_get_paid_post_payments( get_current_user_id(), $arm_page, $arm_perpage );
		}

		public static function arm_ability_list_paid_post_transactions( $input = array() ) {
			global $wpdb, $ARMember, $arm_subscription_plans;
			if ( ! self::arm_verify_paid_post_transactions_permission() ) {
				return new WP_Error( 'arm_unauthorized', __( 'Unauthorized to view transactions.', 'ARMember' ), array( 'status' => 403 ) );
			}

			$page     = ! empty( $input['page'] ) ? max( 1, absint( $input['page'] ) ) : 1;
			$per_page = ! empty( $input['per_page'] ) ? min( 100, max( 1, absint( $input['per_page'] ) ) ) : 10;
			$user_id  = isset( $input['user_id'] ) ? absint( $input['user_id'] ) : 0;
			$plan_id  = isset( $input['plan_id'] ) ? absint( $input['plan_id'] ) : 0;
			$status   = isset( $input['status'] ) ? sanitize_text_field( $input['status'] ) : 'all';
			$gateway  = isset( $input['gateway'] ) ? sanitize_text_field( $input['gateway'] ) : '';

			$table_name = $ARMember->tbl_arm_payment_log;

			$where = 'WHERE 1=1';

			$where .= $wpdb->prepare( ' AND arm_is_post_payment = %d AND arm_is_gift_payment = %d', 1, 0 ); //prevent paid post and gift transaction on AI transaction Lists

			if ( $user_id > 0 ) {
				$where .= $wpdb->prepare( ' AND arm_user_id = %d', $user_id );
			}

			if ( $plan_id > 0 ) {
				$where .= $wpdb->prepare( ' AND arm_plan_id = %d', $plan_id );
			}

			if ( ! empty( $gateway ) ) {
				$where .= $wpdb->prepare( ' AND arm_payment_gateway = %s', $gateway );
			}

			// Payment log holds both text ('success') and legacy numeric ('1') statuses.
			$where .= self::arm_get_transaction_status_where( $status );

			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table_name}` {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			$offset = ( $page - 1 ) * $per_page;
			$sql    = $wpdb->prepare( "SELECT * FROM `{$table_name}` {$where} ORDER BY arm_log_id DESC LIMIT %d OFFSET %d", $per_page, $offset ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows   = $wpdb->get_results( $sql, ARRAY_A );

			$all_plan_names = self::arm_get_plan_names();		
			$items = array();
			if ( ! empty( $rows ) ) {
				foreach ( $rows as $row ) {
					$items[] = self::arm_prepare_paid_post_transactions( $row, $all_plan_names );
				}
			}

			$pagination = self::arm_build_pagination_data( $total, $page, $per_page );

			return array_merge( array( 'items' => $items ), $pagination );
		}

		protected static function arm_get_paid_post_payments( $user_id, $arm_page, $arm_perpage ) {
			global $arm_subscription_plans;

			$is_paid_post = 1;
			$result       = $arm_subscription_plans->arm_member_payments( $user_id, $is_paid_post, $arm_page, $arm_perpage );
			$rows         = ( ! empty( $result['payments'] ) && is_array( $result['payments'] ) ) ? $result['payments'] : array();
			$total        = isset( $result['total'] ) ? (int) $result['total'] : count( $rows );

			$items = array();
			foreach ( $rows as $row ) {
				$items[] = self::arm_prepare_paid_post_payment_item( $row );
			}

			return array_merge( array( 'items' => $items ), self::arm_build_pagination_data( $total, $arm_page, $arm_perpage ) );
		}

		public static function arm_ability_check_coupon_code( $input = array() ) {
			global $arm_manage_coupons;

			if ( ! self::arm_verify_manage_coupons_permission() ) {
				return new WP_Error( 'arm_unauthorized', __( 'Unauthorized to view coupon data.', 'ARMember' ), array( 'status' => 403 ) );
			}

			$coupon_code = isset( $input['coupon_code'] ) ? sanitize_text_field( $input['coupon_code'] ) : '';
			$plan_id     = isset( $input['plan_id'] ) ? absint( $input['plan_id'] ) : 0;

			if ( '' === $coupon_code ) {
				return new WP_Error( 'arm_coupon_not_found', __( 'Coupon code should not be empty.', 'ARMember' ), array( 'status' => 400 ) );
			}

			if ( empty( $plan_id ) ) {
				return new WP_Error( 'arm_plan_not_found', __( 'Select plan ID which you want to apply coupon.', 'ARMember' ), array( 'status' => 400 ) );
			}

			if ( ! is_object( $arm_manage_coupons ) || ! method_exists( $arm_manage_coupons, 'arm_apply_coupon_code' ) ) {
				return new WP_Error( 'arm_service_unavailable', __( 'Coupon service unavailable.', 'ARMember' ), array( 'status' => 500 ) );
			}

			$coupon_apply = $arm_manage_coupons->arm_apply_coupon_code( $coupon_code, $plan_id );
			$coupon_apply = is_array( $coupon_apply ) ? $coupon_apply : array();

			if ( empty( $coupon_apply['status'] ) || 'success' !== $coupon_apply['status'] ) {
				$arm_coupon_message = ! empty( $coupon_apply['message'] ) ? wp_strip_all_tags( $coupon_apply['message'] ) : __( 'Coupon code is not valid', 'ARMember' );
				return new WP_Error( 'arm_coupon_invalid', $arm_coupon_message, array( 'status' => 400 ) );
			}

			return array(
				'valid'                            => true,
				'message'                          => ! empty( $coupon_apply['message'] ) ? wp_strip_all_tags( $coupon_apply['message'] ) : '',
				'coupon_amt'                       => (float) ( $coupon_apply['coupon_amt'] ?? 0 ),
				'total_amt'                        => (float) ( $coupon_apply['total_amt'] ?? 0 ),
				'discount_type'                    => (string) ( $coupon_apply['discount_type'] ?? '' ),
				'discount'                         => (float) ( $coupon_apply['discount'] ?? 0 ),
				'arm_coupon_on_each_subscriptions' => ! empty( $coupon_apply['arm_coupon_on_each_subscriptions'] ) ? (int) $coupon_apply['arm_coupon_on_each_subscriptions'] : 0,
			);
		}

	}
}

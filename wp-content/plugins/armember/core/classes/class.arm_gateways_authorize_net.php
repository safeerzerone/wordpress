<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if (!class_exists('ARM_authorize_net')) {

    class ARM_authorize_net {

        var $arm_autho_pending_checked = false;
        var $arm_autho_pending_rechecking = false;
        var $arm_autho_api_request_failed = false;

        function __construct() {
            add_action('arm_payment_gateway_validation_from_setup', array($this, 'arm_payment_gateway_form_submit_action'), 10, 4);
            add_action('arm_cancel_subscription_gateway_action', array($this, 'arm_cancel_authorize_net_subscription'), 10, 2);
            //add_action('wp', array($this, 'arm_authorize_net_api_handle_response'), 5);

            add_filter('arm_payment_gateway_trial_allowed', array($this, 'arm_autho_trial_allowed_or_not'), 10, 5);

            add_action('arm_on_expire_cancel_subscription', array($this, 'arm_cancel_subscription_instant'), 10, 4);

            add_filter('arm_refund_payment_subscription_authorize_net',array($this,'arm_refund_payment_subscription'),10,2);

            add_filter('arm_display_refund_button_from_outside',array($this,'arm_display_refund_button_from_outside'),10,2);

            add_filter('arm_auto_debit_skip_failed_payment', array($this, 'arm_authorize_net_before_auto_debit_failed_payment'), 10, 4);
        }
        function arm_display_refund_button_from_outside($display,$pg)
        {
            if($pg == 'authorize_net')
            {
                $display = true;
            }
            return $display;
        }

        function arm_refund_payment_subscription($arm_refund_data,$payment_gateway)
        {
            global $wpdb, $ARMember, $arm_global_settings, $payment_done, $arm_payment_gateways, $arm_membership_setup, $arm_manage_coupons, $arm_transaction, $arm_debug_payment_log_id;
            $response = array();
            $arm_transaction_id = !empty($arm_refund_data['arm_transaction_id']) ? $arm_refund_data['arm_transaction_id'] :'';
            if($payment_gateway == 'authorize_net' && !empty($arm_transaction_id))
            {
                $all_payment_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();
                $autho_options = $all_payment_gateways['authorize_net'];

                $arm_refund_type = $arm_refund_data['arm_refund_mode'] ? $arm_refund_data['arm_refund_mode'] : '';
                if($arm_refund_type != 'full') {                    
                    $arm_refund_amount = $arm_refund_data['arm_refund_amount'] ? $arm_refund_data['arm_refund_amount'] : 0;
                } else {
                    $arm_refund_amount = $arm_refund_data['arm_default_refund_amount'] ? $arm_refund_data['arm_default_refund_amount'] : 0;	
                }

                self::arm_LoadAuthorizeNetLibrary($autho_options);
                if (class_exists('AuthorizeNetTD')) {
                    try{
                        $arm_auth_net_get_payment = new AuthorizeNetTD;
                        $get_transaction_response =  $arm_auth_net_get_payment->getTransactionDetails($arm_transaction_id);
                        if(!empty($get_transaction_response->xml->transaction->payment->creditCard->cardNumber)) {
                            $arm_card_number = $get_transaction_response->xml->transaction->payment->creditCard->cardNumber;
                            $arm_refund_payment = new AuthorizeNetAIM;
                            $arm_send_refund_data = array(
                                'card_num' => $arm_card_number,
                                'amount'   => (float)$arm_refund_amount,
                                'trans_id' => $arm_transaction_id
                            );
    
                            $arm_refund_payment->card_num = $arm_card_number;
                            $arm_refund_payment->amount   = (float)$arm_refund_amount;
                            $arm_refund_payment->trans_id = $arm_transaction_id;
                            $arm_refund_response = $arm_refund_payment->credit();    
    
                            
                            $arm_refund_res_body = json_decode(json_encode($arm_refund_response), TRUE);
                            if(!empty($arm_refund_res_body['response_code']) && $arm_refund_res_body['response_code'] == "1") {
                                $response['msg']   = esc_html__( 'Successfully refunded to a member', 'ARMember' );
                                $response['type'] = 'success';
                                0;
                            } else {
                                // $error_msg  = !empty($arm_refund_res_body['error_message']) ? $arm_refund_res_body['error_message'] : esc_html__('Sorry! refund could not be processed', 'ARMember');
                                $error_msg = esc_html__('Sorry! refund could not be processed', 'ARMember');
                                $response['type'] = 'error';
                                $response['msg'] = $error_msg;                        
                            }
                        }
                        else {
                            $response['type'] = 'error';
                            $response['msg'] = esc_html__('Sorry! refund could not be processed', 'ARMember');
                        }
                    }
                    catch (Exception $e){
                        $error_message = $e->getMessage();
                        do_action( 'arm_payment_log_entry', 'authorize_net', 'Authorize.net refund response with error', 'armember', $error_message, $arm_debug_payment_log_id);                    
                        $response['type'] = 'error';
                        $response['msg'] = $error_message;
                   }
                }
                return $response;
            }
        }

        function arm_autho_trial_allowed_or_not($trial_not_allowed, $arm_plan_id, $payment_gateway, $payment_gateway_options, $posted_data)
        {
            if($payment_gateway == "authorize_net"  && (!empty($posted_data['arm_selected_payment_mode']) && $posted_data['arm_selected_payment_mode'] == "auto_debit_subscription") )
            {
                global $arm_subscription_plans;
                $plan = new ARM_Plan($arm_plan_id);
                if ($plan->is_recurring()) {
                    $subscription_plan_detail = $arm_subscription_plans->arm_get_subscription_plan($arm_plan_id);
                    if( !empty($subscription_plan_detail['arm_subscription_plan_options']['trial']) ) {
                        $subscr_trial_detail = $subscription_plan_detail['arm_subscription_plan_options']['trial'];
                        if(!empty($subscr_trial_detail['is_trial_period']) && $subscr_trial_detail['is_trial_period']==1) {
                            $trial_period = isset($subscr_trial_detail['days']) ? $subscr_trial_detail['days'] : 0;
                            $trial_type = isset($subscr_trial_detail['type']) ? $subscr_trial_detail['type'] : 'D';

                            if( $trial_type=='D' && $trial_period > 90 ) {
                                $trial_not_allowed = 1;
                            }
                        }
                    }
                }
            }
            return $trial_not_allowed;
        }


        function arm_cancel_subscription_instant($user_id, $plan, $cancel_plan_action, $planData)
        {
            global $wpdb, $ARMember, $arm_global_settings, $arm_subscription_plans, $arm_member_forms, $arm_payment_gateways, $arm_manage_communication, $arm_subscription_cancel_msg, $arm_debug_payment_log_id;

            $plan_id = isset($plan->ID) ? $plan->ID : 0;
            $arm_cancel_subscription_data = array();
            $arm_cancel_subscription_data = apply_filters('arm_gateway_cancel_subscription_data', $arm_cancel_subscription_data, $user_id, $plan_id, 'authorize_net', 'subscription_id', '', '');


            $arm_debug_log_data = array(
                'user_id' => $user_id,
                'plan' => $plan,
                'cancel_plan_action' => $cancel_plan_action,
                'planData' => $planData,
                'cancel_subscription_data' => $arm_cancel_subscription_data,
            );
            do_action('arm_payment_log_entry', 'authorize_net', 'on expire cancel subscription', 'armember', $arm_debug_log_data, $arm_debug_payment_log_id);

            $arm_plan_data = !empty($arm_cancel_subscription_data['arm_plan_data']) ? $arm_cancel_subscription_data['arm_plan_data'] : array();
            $arm_user_payment_gateway = !empty($arm_plan_data['arm_user_gateway']) ? $arm_plan_data['arm_user_gateway'] : '';
            if(!empty($arm_cancel_subscription_data) && (!empty($arm_user_payment_gateway) && strtolower($arm_user_payment_gateway) == "authorize_net"))
            {
                $arm_payment_mode = !empty($arm_cancel_subscription_data['arm_payment_mode']) ? $arm_cancel_subscription_data['arm_payment_mode'] : 'manual_subscription';

                $arm_subscr_id = !empty($arm_cancel_subscription_data['arm_subscr_id']) ? $arm_cancel_subscription_data['arm_subscr_id'] : '';
                $arm_customer_id = !empty($arm_cancel_subscription_data['arm_customer_id']) ? $arm_cancel_subscription_data['arm_customer_id'] : '';
                $arm_transaction_id = !empty($arm_cancel_subscription_data['arm_transaction_id']) ? $arm_cancel_subscription_data['arm_transaction_id'] : '';
            
                $this->arm_cancel_authorize_net_subscription_immediately($arm_subscr_id, $user_id, $plan_id, $arm_plan_data);
            }
        }

        function arm_cancel_authorize_net_subscription_immediately($subscr_id, $user_id, $plan_id, $planData)
        {
            global $wpdb, $ARMember, $arm_global_settings, $arm_subscription_plans, $arm_member_forms, $arm_payment_gateways, $arm_manage_communication, $arm_subscription_cancel_msg, $arm_debug_payment_log_id;

            $response = "";
            $all_payment_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();
            $autho_options = $all_payment_gateways['authorize_net'];

            $arm_debug_log_data = array(
                'subscr_id' => $subscr_id,
                'user_id' => $user_id,
                'plan_id' => $plan_id,
                'planData' => $planData,
            );
            do_action('arm_payment_log_entry', 'authorize_net', 'cancel subscription request', 'armember', $arm_debug_log_data, $arm_debug_payment_log_id);

            self::arm_LoadAuthorizeNetLibrary($autho_options);
            if (class_exists('AuthorizeNetARB')) 
            {   
                try
                {
                    $request = new AuthorizeNetARB();

                    $refId = 'ref' . time();
                    $request->setRefId($refId);

                    $response = $request->cancelSubscription($subscr_id);

                    $arm_cancel_response_log = array(
                        'subscr_id' => $subscr_id,
                        'result_code' => is_object($response) ? $response->getResultCode() : '',
                        'message_code' => is_object($response) ? $response->getMessageCode() : '',
                        'message_text' => is_object($response) ? $response->getMessageText() : '',
                    );
                    do_action('arm_payment_log_entry', 'authorize_net', 'cancel subscription response', 'armember', $arm_cancel_response_log, $arm_debug_payment_log_id);

                    if ($response->isOk()) 
                    {
                        $planData['subscription_id'] = '';
                        arm_update_user_meta($user_id, 'arm_user_plan_' . $plan_id, $planData);
                    }
                }
                catch(Exception $e)
                {
                    do_action('arm_payment_log_entry', 'authorize_net', 'cancel subscription error', 'armember', $e->getMessage(), $arm_debug_payment_log_id);
                    $arm_enable_debug_mode = isset($autho_options['enable_debug_mode']) ? $autho_options['enable_debug_mode'] : 0;
                    if($arm_enable_debug_mode)
                    {
                        $arm_subscription_cancel_msg = esc_html__("Error in cancel subscription from Authorize.Net.", "ARMember")." ".$e->getMessage();
                    }
                    else
                    {
                        $common_messages = isset($arm_global_settings->common_message) ? $arm_global_settings->common_message : array();
                        $arm_subscription_cancel_msg = isset($common_messages['arm_payment_gateway_subscription_failed_error_msg']) ? $common_messages['arm_payment_gateway_subscription_failed_error_msg'] : esc_html__("Membership plan couldn't cancel. Please contact the site administrator.", 'ARMember');
                    }
                }
            }
            return $response;
        }

        function arm_LoadAuthorizeNetLibrary($config = array()) {
            global $wpdb, $ARMember, $arm_global_settings, $arm_subscription_plans, $arm_member_forms, $arm_payment_gateways;
            if (!empty($config)) {
                if (file_exists(MEMBERSHIP_DIR . "/lib/autoload.php")) {
                    require_once (MEMBERSHIP_DIR . "/lib/autoload.php"); //Load Authorize.Net lib
                }
                $autho_options_mode = ($config['autho_mode'] == 'sandbox') ? true : false;
                $currency = $arm_payment_gateways->arm_get_global_currency();
                @define("AUTHORIZENET_API_LOGIN_ID", $config['autho_api_login_id']);
                @define("AUTHORIZENET_TRANSACTION_KEY", $config['autho_transaction_key']);
                @define("AUTHORIZENET_SANDBOX", $autho_options_mode);
                @define("AUTHORIZENET_CURRENCY", $currency);
            }
        }

        function arm_payment_gateway_form_submit_action($payment_gateway, $payment_gateway_options, $posted_data, $entry_id = 0) {
            global $wpdb, $ARMember, $arm_global_settings, $arm_subscription_plans, $arm_member_forms, $arm_payment_gateways, $authorize_net_auth, $payment_done, $paid_trial_stripe_payment_done, $arm_manage_coupons, $arm_transaction, $arm_members_class, $arm_manage_communication, $arm_debug_payment_log_id,$arm_membership_setup;

            $general_settings = isset($arm_global_settings->global_settings) ? $arm_global_settings->global_settings : array();
            $arm_currency_decimal = isset($general_settings['arm_currency_decimal_digit']) ? $general_settings['arm_currency_decimal_digit'] : 2;

            if ($payment_gateway == 'authorize_net') {
                $entry_data = $arm_payment_gateways->arm_get_entry_data_by_id($entry_id);
                
                if (!empty($entry_data) && !empty($posted_data[$payment_gateway])) {
                    $all_payment_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();
                    if (isset($all_payment_gateways['authorize_net']) && !empty($all_payment_gateways['authorize_net'])) {
                        $user_email_add = $entry_data['arm_entry_email'];
                        $user_id = $entry_data['arm_user_id'];
                        
                        if(!empty($user_id)){
                            $user_info = get_userdata($user_id);
                            $user_firstname = $user_info->first_name;
                            $user_lastname = $user_info->last_name;
                            $user_address = !empty($user_info->address) ? $user_info->address : '';
                            $user_city = !empty($user_info->city) ? $user_info->city : '';
                            $user_state = !empty($user_info->state) ? $user_info->state : '';
                            $user_zip_code = !empty($user_info->zip_code) ? $user_info->zip_code : '';
                            $user_country = !empty($user_info->country) ? $user_info->country : '';
                        }else{
                            $user_firstname = $posted_data['first_name'];
                            $user_lastname = $posted_data['last_name'];
                            $user_address = !empty($posted_data['address']) ? $posted_data['address'] : '';
                            $user_city = !empty($posted_data['city']) ? $posted_data['city'] : '';
                            $user_state = !empty($posted_data['state']) ? $posted_data['state'] : '';
                            $user_zip_code = !empty($posted_data['zip_code']) ? $posted_data['zip_code'] : '';
                            $user_country = !empty($posted_data['country']) ? $posted_data['country'] : '';
                        }
                        
                        $entry_values = arm_maybe_unserialize($entry_data['arm_entry_value']);
                        $payment_cycle = $entry_values['arm_selected_payment_cycle']; 
                        $tax_percentage = isset($entry_values['tax_percentage']) ? $entry_values['tax_percentage'] : 0;

                        $arm_user_old_plan = (isset($entry_values['arm_user_old_plan']) && !empty($entry_values['arm_user_old_plan'])) ? explode(",",$entry_values['arm_user_old_plan']) : array();
                        $setup_id = (isset($entry_values['setup_id']) && !empty($entry_values['setup_id'])) ? $entry_values['setup_id'] : 0 ; 


                        // Filter for calculate submitted data
                        //--------------------------------------
                        $arm_return_data = array();
                        $arm_return_data = apply_filters('arm_calculate_payment_gateway_submit_data', $arm_return_data, $payment_gateway, $payment_gateway_options, $posted_data, $entry_id);

                        do_action('arm_payment_log_entry', 'authorize_net', 'form submit log', 'armember', $arm_return_data, $arm_debug_payment_log_id);

                        $plan_id = !empty($arm_return_data['arm_plan_id']) ? $arm_return_data['arm_plan_id'] : 0;
                        $plan = !empty($arm_return_data['arm_plan_obj']) ? $arm_return_data['arm_plan_obj'] : new ARM_Plan($plan_id);
                        if(empty($plan_id)){
                            $plan_id = (!empty($posted_data['_subscription_plan'])) ? $posted_data['_subscription_plan'] : 0;
                            $plan = new ARM_Plan($plan_id);
                        }
                        $tax_display_type = !empty($arm_return_data['arm_tax_data']['arm_tax_include_exclude_flag']) ? $arm_return_data['arm_tax_data']['arm_tax_include_exclude_flag'] : 0;

                        //--------------------------------------

                        $payment_mode = '';
                        if ($plan->is_recurring()) {
                            $payment_mode = !empty($arm_return_data['arm_payment_mode']) ? $arm_return_data['arm_payment_mode'] : 'manual_subscription';
                        } else {
                            $payment_mode = '';
                        }

                        $plan_action = !empty($arm_return_data['arm_plan_action']) ? $arm_return_data['arm_plan_action'] : 'new_subscription';

                        $plan_payment_type = $plan->payment_type;

                        if($plan->is_recurring())
                        {
                            $plan_recurring_data = $arm_return_data['arm_recurring_data'];
                            $amount = !empty($plan_recurring_data) ? $plan_recurring_data['amount'] : 0;
                        }
                        else{
                            $amount = !empty($plan->amount) ? $plan->amount : 0;
                        }
                        
                        $amount = str_replace(",", "", $amount);

                        $amount = number_format((float)$amount, $arm_currency_decimal, '.','');
                   
                        $autho_card_detail = $posted_data[$payment_gateway];
                        $card_number = $autho_card_detail['card_number'];
                        $exp_month = $autho_card_detail['exp_month'];
                        $exp_year = $autho_card_detail['exp_year'];
                        $cvc = $autho_card_detail['cvc'];
                        $payment_data = array();
                        $first_payment_data = array();
                        $arm_is_trial = '0';
                        $arm_is_first_trial = '0';

                        $autho_options = $all_payment_gateways['authorize_net'];
                        $arm_authorise_enable_debug_mode = isset($autho_options['enable_debug_mode']) ? $autho_options['enable_debug_mode'] : 0;
                        $arm_help_link = '<a href="https://developer.authorize.net/api/reference/features/errorandresponsecodes.html" target="_blank">'.esc_html__('Click Here', 'ARMember').'</a>';
                        self::arm_LoadAuthorizeNetLibrary($autho_options);
                        $maskCCNum = $arm_transaction->arm_mask_credit_card_number($card_number);

                        $extraParam = array('card_number' => $maskCCNum, 'plan_amount' => $amount, 'paid_amount' => $amount, 'tax_percentage' => $tax_percentage);
                        $extraFirstParam = array('card_number' => $maskCCNum, 'plan_amount' => $amount, 'paid_amount' => $amount, 'tax_percentage' => $tax_percentage);

                        $plan_amount = $amount;
                        // Coupon Details 
                        $discount_amt = $coupon_amount = $arm_coupon_discount = 0;
                        $arm_coupon_discount_type = $coupon_code = '';
                        if ($arm_manage_coupons->isCouponFeature && isset($arm_return_data['arm_coupon_data']['arm_coupon_code']) && !empty($arm_return_data['arm_coupon_data']['arm_coupon_code']) && !empty($arm_return_data['arm_coupon_data'])) {

                            $coupon_amount = !empty($arm_return_data['arm_coupon_data']['coupon_amt']) ? $arm_return_data['arm_coupon_data']['coupon_amt'] : 0;
                            $coupon_amount = str_replace(",", "", $coupon_amount);
                            
                            $discount_amt = isset($arm_return_data['arm_coupon_data']['total_amt']) ? $arm_return_data['arm_coupon_data']['total_amt'] : $amount;
                            $discount_amt = str_replace(",", "", $discount_amt);

                            $arm_coupon_discount = $arm_return_data['arm_coupon_data']['discount'];

                            $arm_coupon_on_each_subscriptions = isset($arm_return_data['arm_coupon_data']['arm_coupon_on_each_subscriptions']) ? $arm_return_data['arm_coupon_data']['arm_coupon_on_each_subscriptions'] : '0';

                            $global_currency = $arm_payment_gateways->arm_get_global_currency();

                            $arm_coupon_discount_type = ($arm_return_data['arm_coupon_data']['discount_type'] != 'percentage') ? $global_currency : "%";

                            if ( isset($arm_return_data['arm_coupon_data']['status']) && $arm_return_data['arm_coupon_data']['status'] == "success" ) {
                                $coupon_code = $arm_return_data['arm_coupon_data']['arm_coupon_code'];
                            }
                            if (!empty($coupon_amount) && $coupon_amount > 0) {
                                $extraFirstParam['coupon'] = array(
                                    'coupon_code' => $arm_return_data['arm_coupon_data']['arm_coupon_code'],
                                    'amount' => $coupon_amount,
                                    'arm_coupon_on_each_subscriptions' => $arm_coupon_on_each_subscriptions,
                                );
                                if(!empty($arm_coupon_on_each_subscriptions) && $arm_coupon_discount == 100 && $arm_coupon_discount_type == '%' && $payment_mode == 'auto_debit_subscription')
                                {
                                    $err_msg = esc_html__('Authorize.Net does not allow 100% discounts on recurring subscriptions due to payment gateway limitation. Please modify the coupon or select other coupon.', 'ARMember');
                                    return $payment_done = array('status' => FALSE, 'error' => $err_msg);
                                }
				$extraParam['coupon'] = array(
                                        'coupon_code' => $arm_return_data['arm_coupon_data']['arm_coupon_code'],
                                        'paid_amount' => $discount_amt,
                                        'arm_coupon_on_each_subscriptions' => $arm_coupon_on_each_subscriptions,
                                    );
                                if ( empty($arm_return_data['arm_tax_data']) && !empty($arm_coupon_on_each_subscriptions) ) {
                                    if($arm_coupon_discount_type == '%')
                                    {
                                        $plan_amount = $plan_amount - ($plan_amount * ($arm_coupon_discount /100));
                                    }
                                    else
                                    {
                                        $plan_amount = $plan_amount - $arm_coupon_discount;
                                    }
                                }
                            }
                        } else {
                            $posted_data['arm_coupon_code'] = '';
                        }

                        $payment_done = array();
                        $tax_amount  = 0;
                        

                        if ($plan->is_recurring() && $payment_mode == 'auto_debit_subscription') {

                            if (!($plan->is_support_authorize_net($payment_cycle))) {

                                $err_msg = esc_html__('Payment through Authorize.Net is not supported for selected plan.', 'ARMember');
                                return $payment_done = array('status' => FALSE, 'error' => $err_msg);
                            }

                            //======================= Second Payment Start ====================================//
                            if (class_exists('AuthorizeNet_Subscription')) {
                                $recur_period = $arm_return_data['arm_recurring_data']['period'];
                                $recur_interval = $arm_return_data['arm_recurring_data']['interval'];
                                $recur_cycles = $arm_return_data['arm_recurring_data']['cycles'];
                                if ($plan_action == 'new_subscription') {
                                    if (!empty($recurring_data['trial'])) {
                                        $recur_cycles = (!empty($recur_cycles) && $recur_cycles != 'infinite') ? ($recur_cycles + 1) : $recur_cycles;
                                    }
                                }
                                $recur_cycles = (!empty($recur_cycles) && $recur_cycles != 'infinite') ? ($recur_cycles - 1) : 9999;

                                $recurring_type = (!empty($recur_period)) ? $recur_period : 'days';
                                if ($recurring_type == "D" || $recurring_type == 'days') {
                                    $recurring_type = "days";
                                } else if ($recurring_type == "M") {
                                    $recurring_type = "months";
                                } else if ($recurring_type == "Y") {
                                    $recurring_type = "years";
                                }
                                $arm_startdate_with_trial = false;
                                if ($plan_action == 'new_subscription') {
                                    $arm_startdate_with_trial = true;
                                }
                                $startDate = date('Y-m-d', $arm_members_class->arm_get_start_date_for_auto_debit_plan($plan_id, $arm_startdate_with_trial, $payment_cycle, $plan_action, $user_id)); //phpcs:ignore

                                $subscription = new AuthorizeNet_Subscription;
                                $plan_name = preg_replace('/[^A-Za-z0-9]/', '', $plan->name);
                                $subscription->name = substr($plan_name, 0, 30);

                                if($tax_percentage > 0 && empty($arm_coupon_on_each_subscriptions)){
                                    if( empty( $tax_display_type ) )
                                    {
                                        $tax_amount = !empty($arm_return_data['arm_tax_data']['tax_amount']) ? $arm_return_data['arm_tax_data']['tax_amount'] : 0;
    
                                        $amount = !empty($arm_return_data['arm_tax_data']['tax_final_amount']) ? $arm_return_data['arm_tax_data']['tax_final_amount'] : ($amount + $tax_amount);

                                        /* calculate tax for plan amount*/
                                        $plan_tax_amount = ($tax_percentage * $plan_amount)/100;
                                        $plan_tax_amount = number_format((float)$plan_tax_amount, 2, '.', '');
                                        $plan_amount = $amount;
                                        $plan_amount = number_format((float)$plan_amount, 2, '.', '');
                                    }
                                    else
                                    {
                                        $tax_amount = $arm_membership_setup->arm_calculate_included_tax($amount,$tax_percentage);
                                        $tax_amount = number_format((float)$tax_amount, $arm_currency_decimal, '.', '');
                                    }
                                    $extraParam['paid_amount'] = $amount;
                                }

                                $subscription->amount = trim($plan_amount);
                                $subscription->intervalLength = $recur_interval;
                                $subscription->intervalUnit = $recurring_type;
                                $subscription->startDate = $startDate;
                                $subscription->totalOccurrences = $recur_cycles;
                                $subscription->setCustomFields = $recur_cycles;

                                if(!empty($arm_return_data['arm_recurring_data']['trial']))
                                {
                                    //If trial enable then enable it for subscription.
                                    $arm_trial_amount = number_format((float)$arm_return_data['arm_trial_amount'], $arm_currency_decimal, '.', '');
                                    $subscription->trialAmount = $arm_trial_amount;
                                    $subscription->trialOccurrences = 1;
                                }

                                if (strlen(trim($exp_year)) == 2) {
                                    $exp_year = "20" . trim($exp_year);
                                }

                                $subscription->creditCardCardNumber = trim($card_number);
                                $subscription->creditCardExpirationDate = $exp_year . "-" . $exp_month;
                                $subscription->creditCardCardCode = $cvc;
                                $subscription->billToFirstName = (!empty($user_firstname)) ? trim($user_firstname) : sanitize_user($user_email_add);
                                $subscription->billToLastName = (!empty($user_lastname)) ? trim($user_lastname) : sanitize_user($user_email_add);

                                $request = new AuthorizeNetARB;
                                $response = $request->createSubscription($subscription);
                                // do_action('arm_payment_log_entry', 'authorize_net', 'Subscription creation response', 'armember', $response, $arm_debug_payment_log_id);
                                if ($response->isOk()) {
                                    $subscription_id = $response->getSubscriptionId();
                                    $extraParam['tax_amount'] = $tax_amount;
                                    $payment_data = array(
                                        'arm_user_id' => $user_id,
                                        'arm_first_name'=>$user_firstname,
                                        'arm_last_name'=>$user_lastname,
                                        'arm_plan_id' => $plan->ID,
                                        'arm_payment_gateway' => 'authorize_net',
                                        'arm_payment_type' => $plan_payment_type,
                                        'arm_payer_email' => $user_email_add,
                                        'arm_receiver_email' => '',
                                        'arm_transaction_id' => $subscription_id,
                                        'arm_token' => $subscription_id,
                                        'arm_transaction_payment_type' => $plan_payment_type,
                                        'arm_payment_mode' => $payment_mode,
                                        'arm_transaction_status' => 'completed',
                                        'arm_payment_date' => current_time('mysql'),
                                        'arm_amount' => $amount,
                                        'arm_currency' => AUTHORIZENET_CURRENCY,
                                        'arm_coupon_code' => '',
                                        'arm_is_trial' => $arm_is_trial,
                                        'arm_created_date' => current_time('mysql'),
                                        'arm_coupon_on_each_subscriptions' => @$arm_coupon_on_each_subscriptions,
                                    );

                                //======================= First Payment Start ====================================//
                                    if (class_exists('AuthorizeNetAIM')) {
                                        $trial_amount = !empty($discount_amt) ? $discount_amt : $amount;
                                        $is_first_trial = $tax_again = false;
                                        if ($plan_action == 'new_subscription') {
                                            if (!empty($arm_return_data['arm_recurring_data']['trial'])) {
                                                $is_first_trial = $tax_again = true;
                                                $arm_is_first_trial = '1';
                                                $trial_amount = $arm_return_data['arm_recurring_data']['trial']['amount'];
                                                $trial_period = $arm_return_data['arm_recurring_data']['trial']['period'];
                                                $trial_interval = $arm_return_data['arm_recurring_data']['trial']['interval'];

                                                $extraFirstParam['trial'] = array(
                                                    'amount' => $trial_amount,
                                                    'period' => $trial_period,
                                                    'interval' => $trial_interval,
                                                );
                                            }
                                        }

                                        if (!empty($coupon_amount) && $coupon_amount > 0 && !empty($is_first_trial)) {
                                            if($arm_coupon_discount_type == '%')
                                            {
                                                $trial_amount = $trial_amount - ($trial_amount * ($arm_coupon_discount /100));
                                            }
                                            else
                                            {
                                                $trial_amount = $trial_amount - $arm_coupon_discount;
                                            }
                                            if ($is_first_trial) {
                                                $extraFirstParam['coupon'] = array(
                                                    'coupon_code' => $posted_data['arm_coupon_code'],
                                                    'amount' => $coupon_amount,
                                                );
                                            } else {
                                                $is_first_trial = true;
                                                $trial_interval = 1;
                                            }

                                            $tax_again = true;
                                           
                                            $extraFirstParam['paid_amount'] = $trial_amount;
                                        }

                                        if (strlen(trim($exp_year)) == 4) {
                                            $exp_year = substr(trim($exp_year), 2);
                                        }
                                        $sale = new AuthorizeNetAIM;
                                        $sale->card_num = trim($card_number);
                                        $sale->exp_date = $exp_month . $exp_year;
                                        $sale->first_name = (!empty($user_firstname)) ? trim($user_firstname) : sanitize_user($user_email_add);
                                        $sale->last_name = (!empty($user_lastname)) ? trim($user_lastname) : sanitize_user($user_email_add);
                                        $sale->address = (!empty($user_address)) ? $user_address : '';
                                        $sale->ship_to_address =  (!empty($user_address)) ? $user_address : '';
                                        $sale->city =  (!empty($user_city)) ? $user_city : '';
                                        $sale->ship_to_city =  (!empty($user_city)) ? $user_city : '';
                                        $sale->state =  (!empty($user_state)) ? $user_state : '';
                                        $sale->ship_to_state =  (!empty($user_state)) ? $user_state : '';
                                        $sale->zip =  (!empty($user_zip_code)) ? $user_zip_code : '';
                                        $sale->ship_to_zip =  (!empty($user_zip_code)) ? $user_zip_code : '';

										

                                        $trial_amount = str_replace(",", "", $trial_amount);
                                        if($tax_percentage > 0) {
                                            if( empty( $tax_display_type ) )
                                            {
                                                $tax_amount = ($tax_percentage * $trial_amount)/100;
                                                $tax_amount = number_format((float)$tax_amount, $arm_currency_decimal, '.', '');
                                                $trial_amount = $trial_amount+$tax_amount;
                                                $trial_amount = number_format((float)$trial_amount, $arm_currency_decimal, '.', '');
                                            }
                                            else
                                            {
                                                $tax_amount = $arm_membership_setup->arm_calculate_included_tax($trial_amount,$tax_percentage);
                                                $tax_amount = number_format((float)$tax_amount, $arm_currency_decimal, '.', '');
                                            }
                                            $extraFirstParam['paid_amount'] = $trial_amount;
                                        }

                                        $trial_amount = number_format((float)$trial_amount, $arm_currency_decimal, '.','');
                                        
                                        $sale->amount = trim($trial_amount);
                                        if (!is_null($cvc)) {
                                            $sale->card_code = trim($cvc);
                                        }
                                        $plan_name = preg_replace('/[^A-Za-z0-9]/', '', $plan->name);
                                        $sale->description = substr($plan_name, 0, 250);
                                        $class_methods = get_class_methods($sale);

                                        if ($trial_amount > 0) {
                                            $first_response = $sale->authorizeAndCapture();
                                            do_action('arm_payment_log_entry', 'authorize_net', 'First Authorize.net Payment Response', 'armember', $first_response, $arm_debug_payment_log_id);
                                            if ($first_response->approved) {
                                                 $extraFirstParam['tax_amount'] = $tax_amount;
                                                $first_payment_data = array(
                                                    'arm_user_id' => $user_id,
                                                    'arm_first_name'=>$user_firstname,
                                                    'arm_last_name'=>$user_lastname,
                                                    'arm_plan_id' => $plan->ID,
                                                    'arm_payment_gateway' => 'authorize_net',
                                                    'arm_payment_type' => $plan_payment_type,
                                                    'arm_payer_email' => $user_email_add,
                                                    'arm_receiver_email' => '',
                                                    'arm_transaction_id' => $first_response->transaction_id,
                                                    'arm_token' => $subscription_id,
                                                    'arm_transaction_payment_type' => $plan_payment_type,
                                                    'arm_transaction_status' => 'completed',
                                                    'arm_payment_mode' => $payment_mode,
                                                    'arm_payment_date' => current_time('mysql'),
                                                    'arm_amount' => floatval($trial_amount),
                                                    'arm_currency' => AUTHORIZENET_CURRENCY,
                                                    'arm_coupon_code' => isset($posted_data['arm_coupon_code']) ? $posted_data['arm_coupon_code'] : '',
                                                    'arm_coupon_discount' => @$arm_coupon_discount,
                                                    'arm_coupon_discount_type' => @$arm_coupon_discount_type,
                                                    'arm_is_trial' => $arm_is_first_trial,
                                                    'arm_created_date' => current_time('mysql'),
                                                    'arm_coupon_on_each_subscriptions' => @$arm_coupon_on_each_subscriptions,
                                                );
                                            } else {

                                                // ================ Cancel above subsctription =================== //
                                                $refId = 'ref' . time();
                                                $request->setRefId($refId);
                                                $response = $request->cancelSubscription($subscription_id);
                                                do_action('arm_payment_log_entry', 'authorize_net', 'First Authorize.net Payment Error Response', 'armember', $response, $arm_debug_payment_log_id);
                                                $err_msg = $arm_global_settings->common_message['arm_payment_fail_authorize_net'];
                                                $actual_error = isset($response->response_reason_text) ? $response->response_reason_text : '' ;
                                                $actual_error = !empty($actual_error) ? $actual_error.' '.$arm_help_link : '';
                                                $actualmsg = ($arm_authorise_enable_debug_mode == '1') ? $actual_error : $err_msg;

                                                $err_msg = (!empty($err_msg)) ? $err_msg : esc_html__('Sorry something went wrong while processing payment with Authorize.Net.', 'ARMember');
                                                $err_msg = (!empty($actualmsg)) ? $actualmsg : $err_msg;
                                                $payment_done = array('status' => FALSE, 'error' => $err_msg);
                                            }
                                        } else {
                                            try {
                                                $first_response = $sale->authorizeOnly($amount, trim($card_number), $exp_month . $exp_year);

                                                if ($first_response->approved) {

                                                    $first_payment_data = array(
                                                        'arm_user_id' => $user_id,
                                                        'arm_first_name'=>$user_firstname,
                                                        'arm_last_name'=>$user_lastname,
                                                        'arm_plan_id' => $plan->ID,
                                                        'arm_payment_gateway' => 'authorize_net',
                                                        'arm_payment_type' => $plan_payment_type,
                                                        'arm_payer_email' => $user_email_add,
                                                        'arm_receiver_email' => '',
                                                        'arm_transaction_id' => $first_response->transaction_id,
                                                        'arm_token' => $subscription_id,
                                                        'arm_transaction_payment_type' => $plan_payment_type,
                                                        'arm_transaction_status' => 'completed',
                                                        'arm_payment_mode' => $payment_mode,
                                                        'arm_payment_date' => current_time('mysql'),
                                                        'arm_amount' => floatval($trial_amount),
                                                        'arm_currency' => AUTHORIZENET_CURRENCY,
                                                        'arm_coupon_code' => isset($posted_data['arm_coupon_code']) ? $posted_data['arm_coupon_code'] : '',
                                                        'arm_coupon_discount' => @$arm_coupon_discount,
                                                        'arm_coupon_discount_type' => @$arm_coupon_discount_type,
                                                        'arm_is_trial' => $arm_is_first_trial,
                                                        'arm_created_date' => current_time('mysql'),
                                                        'arm_coupon_on_each_subscriptions' => @$arm_coupon_on_each_subscriptions,
                                                    );
                                                } else {
                                                    // ================ Cancel above subsctription =================== //
                                                    $refId = 'ref' . time();
                                                    $request->setRefId($refId);
                                                    $response = $request->cancelSubscription($subscription_id);

                                                    $err_msg = $arm_global_settings->common_message['arm_invalid_credit_card'];

                                                    $actual_error = isset($response->response_reason_text) ? $response->response_reason_text : '';
                                                    $actual_error = !empty($actual_error) ? $actual_error.' '.$arm_help_link : '';
                                                    $actualmsg = ($arm_authorise_enable_debug_mode == '1') ? $actual_error : $err_msg;

                                                    $err_msg = (!empty($err_msg)) ? $err_msg : esc_html__('Please enter valid card details.', 'ARMember');
                                                    $err_msg = (!empty($actualmsg)) ? $actualmsg : $err_msg;
                                                    return $payment_done = array('status' => FALSE, 'error' => $err_msg);
                                                }
                                            } catch (Exception $e) {

                                                // ================ Cancel above subsctription =================== //
                                                $refId = 'ref' . time();
                                                $request->setRefId($refId);
                                                $response = $request->cancelSubscription($subscription_id);

                                                $err_msg = $arm_global_settings->common_message['arm_unauthorized_credit_card'];

                                                $error_msg = $e->getJsonBody();
                                                $actual_error = isset($error_msg['error']['message']) ? $error_msg['error']['message'] : '';
                                                $actual_error = !empty($actual_error) ? $actual_error.' '.$arm_help_link : '';

                                                $actualmsg = ($arm_authorise_enable_debug_mode == '1') ? $actual_error : $err_msg;

                                                $err_msg = (!empty($err_msg)) ? $err_msg : esc_html__('Your card could not be authorized. Please use a different card.', 'ARMember');
                                                $err_msg = (!empty($actualmsg)) ? $actualmsg : $err_msg;
                                                return $payment_done = array('status' => FALSE, 'error' => $err_msg);
                                            }
                                        }
                                    } else {
                                        // ================ Cancel above subsctription =================== //
                                        
                                        $refId = 'ref' . time();
                                        $request->setRefId($refId);
                                        $response = $request->cancelSubscription($subscription_id);

                                        $err_msg = $arm_global_settings->common_message['arm_payment_fail_authorize_net'];

                                        $actual_error = isset($response->response_reason_text) ? $response->response_reason_text : '';
                                        $actual_error = !empty($actual_error) ? $actual_error.' '.$arm_help_link : '';
                                        $actualmsg = ($arm_authorise_enable_debug_mode == '1') ? $actual_error : $err_msg;

                                        $err_msg = (!empty($err_msg)) ? $err_msg : esc_html__('Sorry something went wrong while processing payment with Authorize.Net.', 'ARMember');
                                        $err_msg = (!empty($actualmsg)) ? $actualmsg : $err_msg;
                                        $payment_done = array('status' => FALSE, 'error' => $err_msg);
                                    }
                                    //======================= First Payment Done ====================================//
                                } else {

                                    $err_msg = $arm_global_settings->common_message['arm_payment_fail_authorize_net'];
                                    
                                    if(!empty($response->xml->messages->resultCode[0]) && $response->xml->messages->resultCode[0]=='Error')
                                    {
                                        $actual_error_code = !empty($response->xml->messages->message->code[0]) ? $response->xml->messages->message->code[0] : '' ;
                                        $actual_error = !empty($response->xml->messages->message->text[0]) ? $response->xml->messages->message->text[0] : '' ;
                                    }
                                    else
                                    {
                                        $actual_error_code = isset($response->response_reason_code) ? $response->response_reason_code : '';
                                        $actual_error = isset($response->response_reason_text) ? $response->response_reason_text : '';
                                    }

                                    $actual_error = !empty($actual_error) ? $actual_error_code.' '.$actual_error.' '.$arm_help_link : '';
                                    $actualmsg = ($arm_authorise_enable_debug_mode == '1') ? $actual_error : $err_msg;

                                    $ARMember->arm_write_response('reputelog authorize.net response1=> '.$actualmsg);
                                    $err_msg = (!empty($err_msg)) ? $err_msg : esc_html__('Sorry something went wrong while processing payment with Authorize.Net.', 'ARMember');
                                    $err_msg = (!empty($actualmsg)) ? $actualmsg : $err_msg;
                                    $payment_done = array('status' => FALSE, 'error' => $err_msg);
                                }
                                //======================= Second Payment Done ====================================//
                            }

                            if (!empty($payment_data) && !empty($first_payment_data)) {

                                $first_payment_data['arm_extra_vars'] = maybe_serialize($extraFirstParam);
                                $payment_data['arm_extra_vars'] = maybe_serialize($extraParam);

                                //============ save First payment ========================//

                                
                            
                                $payment_log_id = $arm_payment_gateways->arm_save_payment_log($first_payment_data);
                                if ($payment_log_id) {
                                    $payment_done = array('status' => TRUE, 'log_id' => $payment_log_id, 'entry_id' => $entry_id);
                                }
                            } else {
                                $err_msg = $arm_global_settings->common_message['arm_payment_fail_authorize_net'];
                                
                                if(!empty($response->xml->messages->resultCode[0]) && $response->xml->messages->resultCode[0]=='Error')
                                {
                                    $actual_error_code = !empty($response->xml->messages->message->code[0]) ? $response->xml->messages->message->code[0] : '' ;
                                    $actual_error = !empty($response->xml->messages->message->text[0]) ? $response->xml->messages->message->text[0] : '' ;
                                }
                                else if(!empty($first_response) && isset($first_response->approved) && isset($first_response->declined) && $first_response->approved==0 && ($first_response->declined==1 || $first_response->error==1) )
                                {
                                    $actual_error_code = isset($first_response->response_reason_code) ? $first_response->response_reason_code: '';
                                    $actual_error = isset($first_response->response_reason_text) ? $first_response->response_reason_text: '';
                                    $actual_error .= !empty($first_response->description) ? ' ('. $first_response->description.')' : '';
                                }
                                else
                                {
                                    $actual_error_code = isset($response->response_reason_code) ? $response->response_reason_code: '';
                                    $actual_error = isset($response->response_reason_text) ? $response->response_reason_text: '';
                                }
                                
                                $actual_error = !empty($actual_error) ? $actual_error_code.' '.$actual_error.' '.$arm_help_link : '';
                                $actualmsg = ($arm_authorise_enable_debug_mode == '1') ? $actual_error : $err_msg;

                                $ARMember->arm_write_response('reputelog authorize.net response2=> '.$actualmsg);
                                
                                $err_msg = (!empty($err_msg)) ? $err_msg : esc_html__('Sorry something went wrong while processing payment with Authorize.Net.', 'ARMember');
                                $err_msg = (!empty($actualmsg)) ? $actualmsg : $err_msg;
                                $payment_done = array('status' => FALSE, 'error' => $err_msg);
                            }
                        } else {
                            if (class_exists('AuthorizeNetAIM')) {
                                if (strlen(trim($exp_year)) == 4) {
                                    $exp_year = substr(trim($exp_year), 2);
                                }

                                
                                $is_trial = false;
                                if ($plan->is_recurring() && $payment_mode == 'manual_subscription') {
                                    $recurring_data = $plan->prepare_recurring_data($payment_cycle);
                                    //Recurring Options
                                    
                                    $recur_period = $recurring_data['period'];
                                    $recur_interval = $recurring_data['interval'];
                                    $recur_cycles = $recurring_data['cycles'];
                                    $recur_cycles = (!empty($recur_cycles) && $recur_cycles != 'infinite') ? $recur_cycles : 9999;
                                    $recurring_type = (!empty($recur_period)) ? $recur_period : 'days';
                                    if ($recurring_type == "D" || $recurring_type == 'days') {
                                        $recurring_type = "days";
                                    } else if ($recurring_type == "M") {
                                        $recurring_type = "months";
                                    } else if ($recurring_type == "Y") {
                                        $recurring_type = "years";
                                    }
                                    //Trial Period Options
                                    $trial_interval = 0;
                                    $allow_trial = true;
                                    if (is_user_logged_in()) {
                                        $user_id = get_current_user_id();
                                        $user_plan = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                                     
                                        if (!empty($user_plan)) {
                                            $allow_trial = false;
                                        }
                                    }
                                    if (!empty($recurring_data['trial']) && $allow_trial) {
                                        $is_trial = true;
                                        $arm_is_trial = '1';
                                        $trial_amount = $recurring_data['trial']['amount'];
                                        $trial_period = $recurring_data['trial']['period'];
                                        $trial_interval = $recurring_data['trial']['interval'];

                                        $extraParam['trial'] = array(
                                            'amount' => $trial_amount,
                                            'period' => $trial_period,
                                            'interval' => $trial_interval,
                                        );
                                    }
                                    if ($is_trial) {
                                        $amount = $trial_amount;
                                    }
                                }

                                if (!empty($coupon_amount) && $coupon_amount > 0) {
                                    $amount = $discount_amt;
                                }

                                if(empty($arm_return_data['arm_is_prorated']))
                                {
                                    if($tax_percentage > 0 && $is_trial){
                                        if( empty( $tax_display_type ) )
                                        {
                                            $amount = $arm_return_data['arm_tax_data']['final_trial_amount'];
                                            $extraParam['tax_amount'] = $arm_return_data['arm_tax_data']['trial_tax_amount'];
                                        }
                                        else
                                        {
                                            $extraParam['tax_amount'] = $arm_membership_setup->arm_calculate_included_tax($trial_amount,$tax_percentage);
                                        }
                                    } else if($tax_percentage > 0 && !$is_trial){
                                        if( empty( $tax_display_type ) )
                                        {
                                            $amount = $arm_return_data['arm_tax_data']['tax_final_amount'];
                                            $tax_amt = 0;
                                            if(!empty($discount_amt))
                                            {
                                                $tax_percent = $arm_return_data['arm_tax_data']['tax_percentage'];
                                                $tax_amt = ($tax_percent * $discount_amt)/100;
                                                $amount = $discount_amt + $tax_amt;
                                            }
                                            $extraParam['tax_amount'] = !empty($tax_amt) ? $tax_amt : $arm_return_data['arm_tax_data']['tax_amount'];
                                        }
                                        else
                                        {
                                            $extraParam['tax_amount'] = $arm_membership_setup->arm_calculate_included_tax($amount,$tax_percentage);
                                        }
                                    }
                                }
                                $amount = str_replace(",", "", $amount);
                                $amount = number_format((float)$amount, $arm_currency_decimal, '.', '');

                                if (($plan->is_recurring() && $payment_mode == 'manual_subscription' && ($amount == 0 || $amount == '0.00')) || ($amount == 0 || $amount == '0.00')) {
                                    $return_array = array();
                                    unset($extraParam['card_number']);
                                    if (is_user_logged_in()) {
                                        $current_user_id = get_current_user_id();
                                        $return_array['arm_user_id'] = $current_user_id;
                                    }
                                    $return_array['arm_first_name']=$user_firstname;
                                    $return_array['arm_last_name']=$user_lastname;
                                    $return_array['arm_plan_id'] = $plan->ID;
                                    $return_array['arm_payment_gateway'] = 'authorize_net';
                                    $return_array['arm_payment_type'] = $plan->payment_type;
                                    $return_array['arm_token'] = '-';
                                    $return_array['arm_payer_email'] = $user_email_add;
                                    $return_array['arm_receiver_email'] = '';
                                    $return_array['arm_transaction_id'] = '-';
                                    $return_array['arm_transaction_payment_type'] = $plan->payment_type;
                                    $return_array['arm_transaction_status'] = 'completed';
                                    $return_array['arm_payment_mode'] = '';
                                    $return_array['arm_payment_date'] = current_time( 'mysql' );
                                    $return_array['arm_amount'] = 0;
                                    $return_array['arm_currency'] = 'USD';
                                    $return_array['arm_coupon_code'] = @$coupon_code;
                                    $return_array['arm_extra_vars'] = maybe_serialize($extraParam);
                                    $return_array['arm_is_trial'] = $arm_is_trial;
                                    $return_array['arm_created_date'] = current_time('mysql');
                                    $return_array['arm_coupon_on_each_subscriptions'] = @$arm_coupon_on_each_subscriptions;
                                    $payment_log_id = $arm_payment_gateways->arm_save_payment_log($return_array);
                                    $payment_data = $return_array;
                                    $payment_done = array('status' => TRUE, 'log_id' => $payment_log_id, 'entry_id' => $entry_id);
                                    if( $plan->is_recurring() && $payment_mode == 'manual_subscription' ){
                                        do_action('arm_after_authorize_net_free_manual_payment',$plan,$payment_log_id,$arm_is_trial,@$coupon_code,$extraParam);
                                    } else {
                                        do_action('arm_after_authorize_net_free_payment',$plan,$payment_log_id,$arm_is_trial,@$coupon_code,$extraParam);
                                    }
                                    return $payment_done;
                                } 
                                else {
                                    $extraParam['paid_amount'] = $amount;
                                    // card is valid
                                    $sale = new AuthorizeNetAIM;
                                    $sale->card_num = trim($card_number);
                                    $sale->exp_date = $exp_month . $exp_year;
                                    $sale->amount = trim($amount);
                                    if (!is_null($cvc)) {
                                        $sale->card_code = trim($cvc);
                                    }
                                    $plan_name = preg_replace('/[^A-Za-z0-9]/', '', $plan->name);
                                    $sale->description = substr($plan_name, 0, 250);
                                    $class_methods = get_class_methods($sale);
                                    $sale->first_name = (!empty($user_firstname)) ? trim($user_firstname) : sanitize_user($user_email_add);
                                    $sale->last_name = (!empty($user_lastname)) ? trim($user_lastname) : sanitize_user($user_email_add);
                                    $sale->address = (!empty($user_address)) ? $user_address : '';
                                    $sale->ship_to_address =  (!empty($user_address)) ? $user_address : '';

                                    if (!empty($authorize_net_auth['transaction_id'])) {
                                        $sale->trans_id = $authorize_net_auth['transaction_id'];
                                        $response = $sale->priorAuthCapture();
                                    } else {
                                        $response = $sale->authorizeAndCapture();
                                    }

                                    do_action('arm_payment_log_entry', 'authorize_net', 'Manual Authorize.net Payment Response', 'armember', $response, $arm_debug_payment_log_id);

                                    if ($plan->is_recurring()) {
                                        $arm_payment_mode = $payment_mode;
                                    } else {
                                        $arm_payment_mode = '';
                                    }
                                    if ($response->approved) {
                                        $payment_data = array(
                                            'arm_user_id' => $user_id,
                                            'arm_first_name'=>$user_firstname,
                                            'arm_last_name'=>$user_lastname,
                                            'arm_plan_id' => $plan->ID,
                                            'arm_payment_gateway' => 'authorize_net',
                                            'arm_payment_type' => $plan_payment_type,
                                            'arm_payer_email' => $user_email_add,
                                            'arm_receiver_email' => '',
                                            'arm_transaction_id' => $response->transaction_id,
                                            'arm_token' => $response->transaction_id,
                                            'arm_transaction_payment_type' => $plan_payment_type,
                                            'arm_transaction_status' => 'completed',
                                            'arm_payment_mode' => $arm_payment_mode,
                                            'arm_payment_date' => current_time('mysql'),
                                            'arm_amount' => floatval($response->amount),
                                            'arm_currency' => AUTHORIZENET_CURRENCY,
                                            'arm_coupon_code' => isset($posted_data['arm_coupon_code']) ? $posted_data['arm_coupon_code'] : '',
                                            'arm_coupon_discount' => @$arm_coupon_discount,
                                            'arm_coupon_discount_type' => @$arm_coupon_discount_type,
                                            'arm_is_trial' => $arm_is_trial,
                                            'arm_created_date' => current_time('mysql'),
                                            'arm_coupon_on_each_subscriptions' => @$arm_coupon_on_each_subscriptions,
                                        );
                                    }
                                }
                            }
                            if (!empty($payment_data)) {
                                $payment_data['arm_extra_vars'] = maybe_serialize($extraParam);
                            
                                $payment_log_id = $arm_payment_gateways->arm_save_payment_log($payment_data);
                                $payment_done = array();
                                if ($payment_log_id) {
                                    $payment_done = array('status' => TRUE, 'log_id' => $payment_log_id, 'entry_id' => $entry_id);
                                    /*
                                    if($plan_action=='recurring_payment')
                                    {
                                        do_action('arm_after_recurring_payment_success_outside',$user_id,$plan->ID,'authorize.net',$payment_mode,$user_subsdata);
                                    }
                                    */
                                }
                            } else {
                                $err_msg = $arm_global_settings->common_message['arm_payment_fail_authorize_net'];

                                do_action('arm_payment_log_entry', 'authorize_net', 'Manual Authorize.net Payment Error Response', 'armember', $response, $arm_debug_payment_log_id);
                                
                                if(!empty($response->xml->messages->resultCode[0]) && $response->xml->messages->resultCode[0]=='Error')
                                {
                                    $actual_error_code = !empty($response->xml->messages->message->code[0]) ? $response->xml->messages->message->code[0] : '' ;
                                    $actual_error = !empty($response->xml->messages->message->text[0]) ? $response->xml->messages->message->text[0] : '' ;
                                }
                                else
                                {
                                    $actual_error_code = isset($response->response_reason_code) ? $response->response_reason_code : '';
                                    $actual_error = isset($response->response_reason_text) ? $response->response_reason_text : '';
                                }
                                $actual_error = !empty($actual_error) ? $actual_error.' '.$arm_help_link : '';
                                $actualmsg = ($arm_authorise_enable_debug_mode == '1') ? $actual_error_code.' '.$actual_error : $err_msg;
                                $ARMember->arm_write_response('reputelog authorize.net response3=> '.$actualmsg);

                                $err_msg = (!empty($err_msg)) ? $err_msg : esc_html__('Sorry something went wrong while processing payment with Authorize.Net.', 'ARMember');
                                $err_msg = (!empty($actualmsg)) ? $actualmsg : $err_msg;
                                $payment_done = array('status' => FALSE, 'error' => $err_msg);
                            }
                        }
                    }
                }
            }
        }

        

        function arm_cancel_authorize_net_subscription($user_id, $plan_id){
            global $wpdb, $ARMember, $arm_global_settings, $arm_subscription_plans, $arm_member_forms, $arm_payment_gateways, $arm_manage_communication, $arm_subscription_cancel_msg, $arm_debug_payment_log_id;

            $all_payment_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();
            if (isset($all_payment_gateways['authorize_net']) && !empty($all_payment_gateways['authorize_net'])) {
                if (!empty($user_id) && $user_id != 0 && !empty($plan_id) && $plan_id != 0) {
                    $arm_cancel_subscription_data = array();
                    $arm_cancel_subscription_data = apply_filters('arm_gateway_cancel_subscription_data', $arm_cancel_subscription_data, $user_id, $plan_id, 'authorize_net', 'subscription_id', '', '');

                    do_action('arm_payment_log_entry', 'authorize_net', 'cancel subscription request', 'armember', $arm_cancel_subscription_data, $arm_debug_payment_log_id);

                    $arm_plan_data = !empty($arm_cancel_subscription_data['arm_plan_data']) ? $arm_cancel_subscription_data['arm_plan_data'] : array();
                    $arm_user_payment_gateway = !empty($arm_plan_data['arm_user_gateway']) ? $arm_plan_data['arm_user_gateway'] : '';
                    if(strtolower($arm_user_payment_gateway) == "authorize_net")
                    {
                        $arm_payment_mode = !empty($arm_cancel_subscription_data['arm_payment_mode']) ? $arm_cancel_subscription_data['arm_payment_mode'] : 'manual_subscription';

                        $arm_subscr_id = !empty($arm_cancel_subscription_data['arm_subscr_id']) ? $arm_cancel_subscription_data['arm_subscr_id'] : '';
                        $arm_customer_id = !empty($arm_cancel_subscription_data['arm_customer_id']) ? $arm_cancel_subscription_data['arm_customer_id'] : '';
                        $arm_transaction_id = !empty($arm_cancel_subscription_data['arm_transaction_id']) ? $arm_cancel_subscription_data['arm_transaction_id'] : '';

                        $arm_cancel_amount = !empty($arm_cancel_subscription_data['arm_cancel_amount']) ? $arm_cancel_subscription_data['arm_cancel_amount'] : 0;

                        if($arm_payment_mode == "auto_debit_subscription"){
                            $response = $this->arm_cancel_authorize_net_subscription_immediately($arm_subscr_id, $user_id, $plan_id, $arm_plan_data);
                        }
                        
                        if(!empty($arm_subscription_cancel_msg))
                        {
                            return;
                        }

                        do_action('arm_cancel_subscription_payment_log_entry', $user_id, $plan_id, 'authorize_net', $arm_subscr_id, $arm_subscr_id, $arm_customer_id, $arm_payment_mode, $arm_cancel_amount);
                    }
                }
            }
        }

        function arm_authorize_net_api_handle_response() {
            global $arm_payment_gateways, $arm_debug_payment_log_id;

            $arm_request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
            $arm_is_listener    = ( ! empty( $_REQUEST['arm-listener'] ) && in_array( $_REQUEST['arm-listener'], array( 'arm_authorizenet_api', 'arm_authorizenet_notify' ), true ) ); //phpcs:ignore
            $arm_has_signature  = ! empty( $_SERVER['HTTP_X_ANET_SIGNATURE'] );
            $arm_content_type   = isset( $_SERVER['CONTENT_TYPE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ) ) ) : '';
            $arm_is_json_post   = ( false !== strpos( $arm_content_type, 'json' ) ) || empty( $_POST ); //phpcs:ignore

            // Authorize.Net allows no query string, so detect the webhook by its JSON body.
            if ( 'POST' !== $arm_request_method || ( ! $arm_is_listener && ! $arm_has_signature && ! $arm_is_json_post ) ) {
                if ( $arm_is_listener ) {
                    status_header( 200 );
                    exit;
                }
                return;
            }

            $arm_raw_body     = file_get_contents( 'php://input' );
            $arm_notification = json_decode( $arm_raw_body, true );

            if ( ! is_array( $arm_notification ) || empty( $arm_notification['eventType'] ) || empty( $arm_notification['notificationId'] ) || ! is_string( $arm_notification['eventType'] ) || strpos( $arm_notification['eventType'], 'net.authorize.' ) !== 0 || ! isset( $arm_notification['payload'] ) ) {
                if ( $arm_is_listener ) {
                    status_header( 200 );
                    exit;
                }
                return;
            }

            $arm_signature_header = isset( $_SERVER['HTTP_X_ANET_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_ANET_SIGNATURE'] ) ) : '';

            do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook', 'payment_gateway', $arm_raw_body, $arm_debug_payment_log_id );

            $all_payment_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();
            $autho_options        = ! empty( $all_payment_gateways['authorize_net'] ) ? $all_payment_gateways['authorize_net'] : array();
            if ( empty( $autho_options ) ) {
                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook ignored - gateway inactive', 'payment_gateway', '', $arm_debug_payment_log_id );
                status_header( 200 );
                exit;
            }

            $arm_signature_verified = false;
            if ( ! empty( $autho_options['autho_signature_key'] ) ) {
                if ( ! $this->arm_authorize_net_verify_webhook_signature( $arm_raw_body, $arm_signature_header, $autho_options ) ) {
                    do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook signature verification failed', 'payment_gateway', array( 'signature_header' => $arm_signature_header ), $arm_debug_payment_log_id );
                    status_header( 401 );
                    exit;
                }
                $arm_signature_verified = true;
            }

            if ( empty( $arm_notification['payload']['id'] ) ) {
                status_header( 200 );
                exit;
            }

            $arm_event_type      = sanitize_text_field( $arm_notification['eventType'] );
            $arm_payload         = $arm_notification['payload'];
            $arm_entity_id       = sanitize_text_field( $arm_payload['id'] );
            $arm_notification_id = ! empty( $arm_notification['notificationId'] ) ? sanitize_text_field( $arm_notification['notificationId'] ) : '';

            $arm_transaction_events = array(
                'net.authorize.payment.authcapture.created',
                'net.authorize.payment.capture.created',
                'net.authorize.payment.priorAuthCapture.created',
                'net.authorize.payment.fraud.approved',
                'net.authorize.payment.fraud.declined',
            );
            $arm_subscription_failed_events = array(
                'net.authorize.customer.subscription.suspended',
                'net.authorize.customer.subscription.failed',
            );

            if ( in_array( $arm_event_type, $arm_transaction_events, true ) ) {

                $arm_result = $this->arm_authorize_net_handle_transaction( $arm_entity_id, $arm_event_type, $arm_notification_id, $autho_options );

                // Subscription not linked yet: let Authorize.Net resend the notification (limited, so the webhook is never disabled).
                if ( 'pending' === $arm_result && $this->arm_authorize_net_request_resend( $arm_entity_id ) ) {
                    status_header( 503 );
                    exit;
                }

            } elseif ( in_array( $arm_event_type, $arm_subscription_failed_events, true ) ) {

                if ( ! $arm_signature_verified ) {
                    $arm_subscription_status = $this->arm_authorize_net_get_subscription_status( $arm_entity_id, $autho_options );
                    if ( empty( $arm_subscription_status ) || 'active' === $arm_subscription_status ) {
                        do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook ignored - subscription status not confirmed', 'payment_gateway', array( 'subscription_id' => $arm_entity_id, 'status' => $arm_subscription_status ), $arm_debug_payment_log_id );
                        status_header( 200 );
                        exit;
                    }
                }

                $arm_response = array(
                    'x_response_code'          => 2,
                    'x_response_reason_code'   => 0,
                    'x_response_reason_text'   => $arm_event_type,
                    'x_trans_id'               => '',
                    'x_subscription_id'        => $arm_entity_id,
                    'x_subscription_paynum'    => 0,
                    'x_type'                   => 'auth_capture',
                    'x_amount'                 => ! empty( $arm_payload['amount'] ) ? $arm_payload['amount'] : 0,
                    'x_email'                  => '',
                    'arm_webhook_event_type'   => $arm_event_type,
                    'arm_webhook_notification' => $arm_notification_id,
                );

                $this->arm_authorize_net_process_recurring_notification( $arm_response );
            } else {
                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook event not handled', 'payment_gateway', $arm_event_type, $arm_debug_payment_log_id );
            }

            status_header( 200 );
            exit;
        }

        /* Process a transaction event. Returns processed, ignored, not_found or pending (subscription not linked yet). */
        function arm_authorize_net_handle_transaction( $arm_trans_id, $arm_event_type, $arm_notification_id, $autho_options ) {
            global $wpdb, $ARMember, $arm_debug_payment_log_id;

            $arm_transaction = $this->arm_authorize_net_get_transaction_details( $arm_trans_id, $autho_options );

            if ( empty( $arm_transaction ) ) {
                // Authorize.Net has no such transaction (e.g. "Test Webhook"), so nothing to wait for.
                if ( ! $this->arm_autho_api_request_failed ) {
                    return 'not_found';
                }

                // Request did not reach Authorize.Net: keep it for a later check.
                $this->arm_authorize_net_add_pending_transaction( $arm_trans_id, $arm_event_type );
                return 'pending';
            }

            $arm_subscription_id = ! empty( $arm_transaction['subscription']['id'] ) ? sanitize_text_field( $arm_transaction['subscription']['id'] ) : '';

            if ( empty( $arm_subscription_id ) ) {
                // First (checkout) payments are already logged by ARMember.
                $arm_known_trans = $wpdb->get_var( $wpdb->prepare( "SELECT `arm_log_id` FROM `" . $ARMember->tbl_arm_payment_log . "` WHERE `arm_payment_gateway` = %s AND `arm_transaction_id` = %s LIMIT 1", 'authorize_net', $arm_trans_id ) ); //phpcs:ignore --Reason $ARMember->tbl_arm_payment_log is a table name
                if ( ! empty( $arm_known_trans ) ) {
                    $this->arm_authorize_net_remove_pending_transaction( $arm_trans_id );
                    do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook ignored - not a subscription transaction', 'payment_gateway', $arm_trans_id, $arm_debug_payment_log_id );
                    return 'ignored';
                }

                // Keep it for the check before the failed payment.
                $this->arm_authorize_net_add_pending_transaction( $arm_trans_id, $arm_event_type );
                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook subscription id not received', 'payment_gateway', $arm_trans_id, $arm_debug_payment_log_id );
                return 'pending';
            }

            $this->arm_authorize_net_remove_pending_transaction( $arm_trans_id );

            $arm_response_code = ! empty( $arm_transaction['responseCode'] ) ? (int) $arm_transaction['responseCode'] : 0;
            if ( 'net.authorize.payment.fraud.declined' === $arm_event_type ) {
                $arm_response_code = 2;
            }

            $arm_amount = ! empty( $arm_transaction['settleAmount'] ) ? $arm_transaction['settleAmount'] : ( ! empty( $arm_transaction['authAmount'] ) ? $arm_transaction['authAmount'] : 0 );

            // Map to legacy Silent Post keys used by the shared flow.
            $arm_response = array(
                'x_response_code'          => $arm_response_code,
                'x_response_reason_code'   => ! empty( $arm_transaction['responseReasonCode'] ) ? (int) $arm_transaction['responseReasonCode'] : 0,
                'x_response_reason_text'   => ! empty( $arm_transaction['responseReasonDescription'] ) ? sanitize_text_field( $arm_transaction['responseReasonDescription'] ) : '',
                'x_trans_id'               => sanitize_text_field( $arm_transaction['transId'] ),
                'x_subscription_id'        => $arm_subscription_id,
                'x_subscription_paynum'    => ! empty( $arm_transaction['subscription']['payNum'] ) ? (int) $arm_transaction['subscription']['payNum'] : 0,
                'x_type'                   => 'auth_capture',
                'x_amount'                 => $arm_amount,
                'x_email'                  => ! empty( $arm_transaction['customer']['email'] ) ? sanitize_email( $arm_transaction['customer']['email'] ) : '',
                'arm_webhook_event_type'   => $arm_event_type,
                'arm_webhook_notification' => $arm_notification_id,
            );

            $this->arm_authorize_net_process_recurring_notification( $arm_response );

            // A renewal arrived: also recover earlier cycles that are still waiting (kept small to answer the webhook quickly).
            if ( 1 === $arm_response_code ) {
                $this->arm_authorize_net_recheck_pending_transactions( $autho_options, 5 );
            }

            return 'processed';
        }

        /* Answer 503 for the first deliveries of a notification so Authorize.Net resends it (3 x 3 min, then 8 h apart). */
        function arm_authorize_net_request_resend( $arm_trans_id ) {
            global $arm_debug_payment_log_id;

            // Authorize.Net disables the webhook after 10 failed retries, so stay well below that.
            $arm_max_resend = (int) apply_filters( 'arm_authorize_net_webhook_max_resend', 6 );
            $arm_key        = 'arm_autho_resend_' . md5( $arm_trans_id );
            $arm_count      = (int) get_transient( $arm_key );

            if ( $arm_count >= $arm_max_resend ) {
                return false;
            }

            set_transient( $arm_key, $arm_count + 1, 4 * DAY_IN_SECONDS );
            do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook resend requested', 'payment_gateway', array( 'trans_id' => $arm_trans_id, 'resend' => $arm_count + 1 ), $arm_debug_payment_log_id );

            return true;
        }

        /* Re-check transactions whose subscription ID was not received (newest first). */
        function arm_authorize_net_recheck_pending_transactions( $autho_options, $arm_limit = 10 ) {
            if ( $this->arm_autho_pending_rechecking ) {
                return;
            }

            $arm_pending = get_option( 'arm_authorize_net_pending_transactions', array() );
            if ( empty( $arm_pending ) || ! is_array( $arm_pending ) ) {
                return;
            }

            $this->arm_autho_pending_rechecking = true;
            foreach ( array_slice( array_reverse( $arm_pending, true ), 0, $arm_limit, true ) as $arm_pending_id => $arm_pending_data ) {
                $arm_pending_event = ! empty( $arm_pending_data['event'] ) ? $arm_pending_data['event'] : 'net.authorize.payment.authcapture.created';
                $this->arm_authorize_net_handle_transaction( (string) $arm_pending_id, $arm_pending_event, '', $autho_options );
            }
            $this->arm_autho_pending_rechecking = false;
        }

        /* Re-process one Authorize.Net transaction (e.g. a renewal that could not be matched). */
        function arm_authorize_net_reprocess_transaction( $arm_trans_id ) {
            global $arm_payment_gateways;

            $all_payment_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();
            if ( empty( $arm_trans_id ) || empty( $all_payment_gateways['authorize_net'] ) ) {
                return 'inactive';
            }

            return $this->arm_authorize_net_handle_transaction( sanitize_text_field( $arm_trans_id ), 'net.authorize.payment.authcapture.created', '', $all_payment_gateways['authorize_net'] );
        }

        function arm_authorize_net_add_pending_transaction( $arm_trans_id, $arm_event_type ) {
            $arm_pending = get_option( 'arm_authorize_net_pending_transactions', array() );
            $arm_pending = is_array( $arm_pending ) ? $arm_pending : array();

            if ( ! isset( $arm_pending[ $arm_trans_id ] ) ) {
                $arm_pending[ $arm_trans_id ] = array( 'event' => $arm_event_type, 'time' => time() );
            }

            // Keep the list small.
            foreach ( $arm_pending as $arm_pending_id => $arm_pending_data ) {
                if ( empty( $arm_pending_data['time'] ) || $arm_pending_data['time'] < time() - 100 * DAY_IN_SECONDS ) {
                    unset( $arm_pending[ $arm_pending_id ] );
                }
            }
            if ( count( $arm_pending ) > 100 ) {
                $arm_pending = array_slice( $arm_pending, -100, null, true );
            }

            update_option( 'arm_authorize_net_pending_transactions', $arm_pending, false );
        }

        function arm_authorize_net_remove_pending_transaction( $arm_trans_id ) {
            $arm_pending = get_option( 'arm_authorize_net_pending_transactions', array() );
            if ( is_array( $arm_pending ) && isset( $arm_pending[ $arm_trans_id ] ) ) {
                unset( $arm_pending[ $arm_trans_id ] );
                update_option( 'arm_authorize_net_pending_transactions', $arm_pending, false );
            }
        }

        /* Before an Authorize.Net plan is marked as failed, re-check renewals whose subscription ID was not received. */
        function arm_authorize_net_before_auto_debit_failed_payment( $arm_skip, $user_id, $plan_id, $planData ) {
            global $arm_payment_gateways, $arm_debug_payment_log_id;

            if ( $arm_skip || empty( $planData['arm_user_gateway'] ) || 'authorize_net' !== $planData['arm_user_gateway'] ) {
                return $arm_skip;
            }

            // Check only when the payment is about to fail or the grace period has ended.
            if ( ! empty( $planData['arm_is_user_in_grace'] ) && ! empty( $planData['arm_grace_period_end'] ) && $planData['arm_grace_period_end'] > current_time( 'timestamp' ) ) {
                return $arm_skip;
            }

            if ( empty( $this->arm_autho_pending_checked ) ) {
                $this->arm_autho_pending_checked = true;

                $all_payment_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();
                if ( ! empty( $all_payment_gateways['authorize_net'] ) ) {
                    $this->arm_authorize_net_recheck_pending_transactions( $all_payment_gateways['authorize_net'] );
                }
            }

            $arm_current_plan = arm_get_user_meta( $user_id, 'arm_user_plan_' . $plan_id, true );
            if ( ! empty( $arm_current_plan['arm_next_due_payment'] ) && $arm_current_plan['arm_next_due_payment'] > $planData['arm_next_due_payment'] ) {
                do_action( 'arm_payment_log_entry', 'authorize_net', 'failed payment skipped - renewal received', 'payment_gateway', array( 'user_id' => $user_id, 'plan_id' => $plan_id ), $arm_debug_payment_log_id );
                return true;
            }

            return $arm_skip;
        }

        function arm_authorize_net_verify_webhook_signature( $arm_raw_body, $arm_signature_header, $autho_options ) {
            $arm_signature_key = ! empty( $autho_options['autho_signature_key'] ) ? trim( $autho_options['autho_signature_key'] ) : '';
            if ( empty( $arm_signature_key ) || empty( $arm_signature_header ) || '' === $arm_raw_body ) {
                return false;
            }

            $arm_received_hash = strtoupper( trim( preg_replace( '/^sha512=/i', '', $arm_signature_header ) ) );
            $arm_expected_hash = strtoupper( hash_hmac( 'sha512', $arm_raw_body, $arm_signature_key ) );

            return hash_equals( $arm_expected_hash, $arm_received_hash );
        }

        function arm_authorize_net_get_transaction_details( $arm_trans_id, $autho_options ) {
            global $arm_debug_payment_log_id;

            $this->arm_autho_api_request_failed = false;

            if ( empty( $arm_trans_id ) || empty( $autho_options['autho_api_login_id'] ) || empty( $autho_options['autho_transaction_key'] ) ) {
                return array();
            }
            $arm_api_url = ( ! empty( $autho_options['autho_mode'] ) && 'live' === $autho_options['autho_mode'] ) ? 'https://api.authorize.net/xml/v1/request.api' : 'https://apitest.authorize.net/xml/v1/request.api';
            $arm_request_body = array(
                'getTransactionDetailsRequest' => array(
                    'merchantAuthentication' => array(
                        'name'           => $autho_options['autho_api_login_id'],
                        'transactionKey' => $autho_options['autho_transaction_key'],
                    ),
                    'transId'                => $arm_trans_id,
                ),
            );
            $arm_api_response = wp_remote_post(
                $arm_api_url,
                array(
                    'timeout' => 30,
                    'headers' => array( 'Content-Type' => 'application/json' ),
                    'body'    => wp_json_encode( $arm_request_body ),
                )
            );
            if ( is_wp_error( $arm_api_response ) ) {
                $this->arm_autho_api_request_failed = true;
                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook transaction details request error', 'payment_gateway', $arm_api_response->get_error_message(), $arm_debug_payment_log_id );
                return array();
            }
            $arm_body = preg_replace( '/^\xEF\xBB\xBF/', '', wp_remote_retrieve_body( $arm_api_response ) );
            $arm_data = json_decode( $arm_body, true );
            if ( empty( $arm_data['messages']['resultCode'] ) ) {
                // No valid API answer (e.g. gateway error page).
                $this->arm_autho_api_request_failed = true;
            }
            if ( empty( $arm_data['messages']['resultCode'] ) || 'Ok' !== $arm_data['messages']['resultCode'] || empty( $arm_data['transaction'] ) ) {
                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook transaction details not found', 'payment_gateway', array( 'trans_id' => $arm_trans_id, 'response' => ! empty( $arm_data['messages'] ) ? $arm_data['messages'] : $arm_body ), $arm_debug_payment_log_id );
                return array();
            }
            do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook transaction details', 'payment_gateway', $arm_data['transaction'], $arm_debug_payment_log_id );
            return $arm_data['transaction'];
        }

        function arm_authorize_net_get_subscription_status( $arm_subscription_id, $autho_options ) {
            global $arm_debug_payment_log_id;

            if ( empty( $arm_subscription_id ) || empty( $autho_options['autho_api_login_id'] ) || empty( $autho_options['autho_transaction_key'] ) ) {
                return '';
            }
            $arm_api_url = ( ! empty( $autho_options['autho_mode'] ) && 'live' === $autho_options['autho_mode'] ) ? 'https://api.authorize.net/xml/v1/request.api' : 'https://apitest.authorize.net/xml/v1/request.api';
            $arm_api_response = wp_remote_post(
                $arm_api_url,
                array(
                    'timeout' => 30,
                    'headers' => array( 'Content-Type' => 'application/json' ),
                    'body'    => wp_json_encode(
                        array(
                            'ARBGetSubscriptionStatusRequest' => array(
                                'merchantAuthentication' => array(
                                    'name'           => $autho_options['autho_api_login_id'],
                                    'transactionKey' => $autho_options['autho_transaction_key'],
                                ),
                                'subscriptionId'         => $arm_subscription_id,
                            ),
                        )
                    ),
                )
            );
            if ( is_wp_error( $arm_api_response ) ) {
                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook subscription status request error', 'payment_gateway', $arm_api_response->get_error_message(), $arm_debug_payment_log_id );
                return '';
            }
            $arm_data = json_decode( preg_replace( '/^\xEF\xBB\xBF/', '', wp_remote_retrieve_body( $arm_api_response ) ), true );
            if ( empty( $arm_data['messages']['resultCode'] ) || 'Ok' !== $arm_data['messages']['resultCode'] || empty( $arm_data['status'] ) ) {
                return '';
            }

            return strtolower( sanitize_text_field( $arm_data['status'] ) );
        }

        function arm_authorize_net_process_recurring_notification( $arm_response ) {
            global $wpdb, $ARMember, $arm_subscription_plans, $arm_payment_gateways, $arm_debug_payment_log_id, $arm_manage_communication;

            $subscription_id = ! empty( $arm_response['x_subscription_id'] ) ? sanitize_text_field( $arm_response['x_subscription_id'] ) : '';
            if ( empty( $subscription_id ) ) {
                return;
            }

            $response_code   = (int) $arm_response['x_response_code'];
            $reason_code     = (int) $arm_response['x_response_reason_code'];
            $payment_type    = $arm_response['x_type'];
            $x_trans_id      = $arm_response['x_trans_id'];
            $transaction_id  = ! empty( $x_trans_id ) ? $x_trans_id : $subscription_id;

            $arm_subscription_field_name   = 'x_subscription_id';
            $arm_token_field_name          = 'x_subscription_id';
            $arm_transaction_id_field_name = ! empty( $x_trans_id ) ? 'x_trans_id' : 'x_subscription_id';

            $payLog = $wpdb->get_row( $wpdb->prepare( "SELECT `arm_log_id`, `arm_user_id`, `arm_plan_id`, `arm_token`, `arm_amount`, `arm_currency`, `arm_payer_email`, `arm_extra_vars`, `arm_first_name`, `arm_last_name`, `arm_payment_mode` FROM `" . $ARMember->tbl_arm_payment_log . "` WHERE `arm_token`= %s ORDER BY `arm_log_id` DESC", $subscription_id ) ); //phpcs:ignore --Reason $ARMember->tbl_arm_payment_log is a table name
            if ( empty( $payLog ) ) {
                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook ignored - subscription not found in ARMember', 'payment_gateway', $subscription_id, $arm_debug_payment_log_id );
                return;
            }

            $user_id = (int) $payLog->arm_user_id;
            $plan_id = (int) $payLog->arm_plan_id;

            $arm_entry_id = 0;
            if ( ! empty( $user_id ) && ! empty( $plan_id ) ) {
                $entry_data   = $wpdb->get_row( $wpdb->prepare( "SELECT `arm_entry_id` FROM `" . $ARMember->tbl_arm_entries . "` WHERE `arm_entry_value` LIKE '%authorize_net%' AND `arm_user_id`=%d AND arm_plan_id=%d ORDER BY arm_entry_id DESC", $user_id, $plan_id ) ); //phpcs:ignore --Reason $ARMember->tbl_arm_entries is a table name
                $arm_entry_id = ! empty( $entry_data ) ? $entry_data->arm_entry_id : 0;
                if ( empty( $arm_entry_id ) ) {
                    $user_info = get_userdata( $user_id );
                    if ( ! empty( $user_info ) ) {
                        $entry_data   = $wpdb->get_row( $wpdb->prepare( "SELECT `arm_entry_id` FROM `" . $ARMember->tbl_arm_entries . "` WHERE `arm_entry_value` LIKE '%authorize_net%' AND `arm_entry_email`=%s AND arm_plan_id=%d ORDER BY arm_entry_id DESC", $user_info->user_email, $plan_id ) ); //phpcs:ignore --Reason $ARMember->tbl_arm_entries is a table name
                        $arm_entry_id = ! empty( $entry_data ) ? $entry_data->arm_entry_id : 0;
                    }
                }
            }

            if ( 1 === $response_code ) {
                // Skip already processed transaction.
                if ( ! empty( $x_trans_id ) ) {
                    $arm_already_logged = $wpdb->get_var( $wpdb->prepare( "SELECT `arm_log_id` FROM `" . $ARMember->tbl_arm_payment_log . "` WHERE `arm_payment_gateway` = %s AND `arm_transaction_id` = %s LIMIT 1", 'authorize_net', $x_trans_id ) ); //phpcs:ignore --Reason $ARMember->tbl_arm_payment_log is a table name
                    if ( ! empty( $arm_already_logged ) ) {
                        do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook duplicate transaction ignored', 'payment_gateway', $x_trans_id, $arm_debug_payment_log_id );
                        return;
                    }
                }

                // Shared flow stops (die) on a transaction it has already seen.
                if ( ! empty( $x_trans_id ) && get_transient( 'arm_authorize_net_trans_' . $x_trans_id ) ) {
                    do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook duplicate transaction ignored', 'payment_gateway', $x_trans_id, $arm_debug_payment_log_id );
                    return;
                }

                $_POST['payment_status'] = 'success';

                $arm_webhook_save_membership_data = apply_filters( 'arm_modify_payment_webhook_data', array(), $arm_response, 'authorize_net', $subscription_id, $transaction_id, $arm_entry_id, $subscription_id, $arm_subscription_field_name, $arm_token_field_name, $arm_transaction_id_field_name );

                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook membership data', 'payment_gateway', $arm_webhook_save_membership_data, $arm_debug_payment_log_id );

                if ( ! empty( $arm_entry_id ) && ! empty( $user_id ) && ! empty( $plan_id ) ) {
                    global $arm_membership_setup, $arm_payment_gateways;

                    $all_payment_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();
                    $autho_mode           = ! empty( $all_payment_gateways['authorize_net']['autho_mode'] ) ? $all_payment_gateways['authorize_net']['autho_mode'] : 'sandbox';
                    $payment_mode         = ! empty( $payLog->arm_payment_mode ) ? $payLog->arm_payment_mode : 'auto_debit_subscription';
                    $arm_paid_amount      = ( isset( $arm_response['x_amount'] ) && '' !== $arm_response['x_amount'] ) ? $arm_response['x_amount'] : $payLog->arm_amount;

                    $arm_renewal_response = array(
                        'arm_payment_gateway_trans_id' => $transaction_id,
                        'arm_payment_gateway_token'    => $subscription_id,
                        'arm_payment_gateway_subs_id'  => $subscription_id,
                        'arm_payment_type'             => 'subscription',
                        'payment_type'                 => 'subscription',
                        'payment_status'               => 'success',
                        'arm_payment_mode'             => $payment_mode,
                        'arm_payer_email'              => $payLog->arm_payer_email,
                        'arm_first_name'               => $payLog->arm_first_name,
                        'arm_last_name'                => $payLog->arm_last_name,
                        'arm_coupon_code'              => '',
                        'arm_is_trial'                 => '0',
                        'currency'                     => $payLog->arm_currency,
                        'payment_amount'               => $arm_paid_amount,
                        'plan_action'                  => 'recurring_subscription',
                    );
                    $arm_renewal_extra_vars = array(
                        'payment_type' => 'authorize_net',
                        'payment_mode' => $autho_mode,
                        'paid_amount'  => $arm_paid_amount,
                        'subs_id'      => $subscription_id,
                        'trans_id'     => $transaction_id,
                        'pay_num'      => $arm_response['x_subscription_paynum'],
                        'date'         => current_time( 'mysql' ),
                    );

                    $payment_log_id = $arm_membership_setup->arm_store_payment_log( $arm_renewal_response, $user_id, $plan_id, $arm_renewal_extra_vars, '1', 'authorize_net' );

                    do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook renewal payment log', 'payment_gateway', array( 'payment_log_id' => $payment_log_id, 'user_id' => $user_id, 'plan_id' => $plan_id, 'trans_id' => $transaction_id ), $arm_debug_payment_log_id );
                } else {
                    do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook renewal not recorded - entry/user/plan missing', 'payment_gateway', array( 'entry_id' => $arm_entry_id, 'user_id' => $user_id, 'plan_id' => $plan_id ), $arm_debug_payment_log_id );
                }
                return;
            }

            if ( empty( $user_id ) || empty( $plan_id ) ) {
                return;
            }

            $arm_failed_key = 'arm_autho_whk_' . md5( $subscription_id . '|' . gmdate( 'Ymd' ) . '|' . ( 4 === $response_code ? 'held' : 'failed' ) );
            if ( get_transient( $arm_failed_key ) ) {
                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook duplicate failure notification ignored', 'payment_gateway', $arm_response, $arm_debug_payment_log_id );
                return;
            }
            set_transient( $arm_failed_key, 1, DAY_IN_SECONDS );

            $payment_mode  = ! empty( $payLog->arm_payment_mode ) ? $payLog->arm_payment_mode : 'auto_debit_subscription';
            $user_subsdata = get_user_meta( $user_id, 'arm_user_plan_' . $plan_id, true );
            $arm_debug_log_data = array(
                'response_code' => $response_code,
                'reason_code'   => $reason_code,
                'user_id'       => $user_id,
                'plan_id'       => $plan_id,
                'event'         => $arm_response['arm_webhook_event_type'],
            );

            if ( 2 === $response_code || 3 === $response_code ) {
                do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook failed notification', 'payment_gateway', $arm_debug_log_data, $arm_debug_payment_log_id );
                $_POST['payment_status'] = 'failed';
                $arm_subscription_plans->arm_user_plan_status_action( array( 'plan_id' => $plan_id, 'user_id' => $user_id, 'action' => 'failed_payment' ), true );
                do_action( 'arm_after_recurring_payment_failed_outside', $user_id, $plan_id, 'authorize.net', $payment_mode, $user_subsdata );
            } else if( 1 !== $response_code ) {
                $_POST['payment_status'] = 'failed';
                do_action( 'arm_handle_authorize_net_unknown_error_from_outside', $user_id, $plan_id, $response_code, $reason_code );
            }

            $payment_data = array(
                'arm_user_id'                  => $user_id,
                'arm_first_name'               => $payLog->arm_first_name,
                'arm_last_name'                => $payLog->arm_last_name,
                'arm_plan_id'                  => $plan_id,
                'arm_payment_gateway'          => 'authorize_net',
                'arm_payment_type'             => 'subscription',
                'arm_token'                    => $subscription_id,
                'arm_payer_email'              => $payLog->arm_payer_email,
                'arm_receiver_email'           => '',
                'arm_transaction_id'           => $transaction_id,
                'arm_transaction_payment_type' => $payment_type,
                'arm_transaction_status'       => sanitize_text_field( $_POST['payment_status'] ), //phpcs:ignore
                'arm_payment_mode'             => $payment_mode,
                'arm_payment_date'             => current_time( 'mysql' ),
                'arm_amount'                   => ! empty( $arm_response['x_amount'] ) ? $arm_response['x_amount'] : $payLog->arm_amount,
                'arm_currency'                 => $payLog->arm_currency,
                'arm_coupon_code'              => '',
                'arm_extra_vars'               => maybe_serialize( array( 'paid_amount' => 0, 'webhook_event' => $arm_response['arm_webhook_event_type'] ) ),
                'arm_is_trial'                 => '0',
                'arm_created_date'             => current_time( 'mysql' ),
            );

            do_action( 'arm_payment_log_entry', 'authorize_net', 'webhook payment log', 'payment_gateway', $payment_data, $arm_debug_payment_log_id );

            if ( 1 === $response_code ) {
                $arm_payment_gateways->arm_save_payment_log( $payment_data );
            }
        }

    }

}
global $arm_authorize_net;
$arm_authorize_net = new ARM_authorize_net();

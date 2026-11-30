<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if (!class_exists('ARM_shortcodes')) {

    class ARM_shortcodes {

        function __construct() {
            global $wpdb, $ARMember, $arm_slugs;
            /* Build Shortcodes For `armif` */
            add_action('parse_request', array($this, 'arm_build_armif_shortcodes'), 1);
            add_action('parse_request', array($this, 'arm_build_armnotif_shortcodes'), 1);
            /* Build Shortcodes For Subscription Plans */
            add_shortcode('arm_plan', array($this, 'arm_plan_shortcode_func'));
            add_shortcode('arm_plan_not', array($this, 'arm_plan_not_shortcode_func'));

            add_shortcode('arm_restrict_content', array($this, 'arm_restrict_content_shortcode_func'));
            add_shortcode('arm_content', array($this, 'arm_content_shortcode_func'));
            add_shortcode('arm_not_login_content', array($this, 'arm_not_login_content_shortcode_func'));
            add_shortcode('arm_template', array($this, 'arm_template_shortcode_func'));
            add_shortcode('arm_account_detail', array($this, 'arm_account_detail_shortcode_func'));
            add_shortcode('arm_view_profile', array($this, 'arm_view_profile_shortcode_func'));
            add_shortcode('arm_member_transaction', array($this, 'arm_member_transaction_func'));
            add_shortcode('arm_close_account', array($this, 'arm_close_account_shortcode_func'));
            add_shortcode('arm_membership', array($this, 'arm_membership_detail_shortcode_func'));
           
            add_shortcode('arm_conditional_redirection', array($this, 'arm_conditional_redirection_shortcode_func'));
            add_shortcode('arm_conditional_redirection_role', array($this, 'arm_conditional_redirection_by_user_role_shortcode_func'));
            add_shortcode('arm_username', array($this, 'arm_username_func'));
            add_shortcode('arm_userid', array($this, 'arm_userid_func'));
            add_shortcode('arm_displayname', array($this, 'arm_displayname_func'));
            add_shortcode('arm_avatar', array($this, 'arm_avatar_func'));
            add_shortcode('arm_if_user_in_trial', array($this, 'arm_if_user_in_trial_func'));
            add_shortcode('arm_not_if_user_in_trial', array($this, 'arm_not_if_user_in_trial_func'));
            add_shortcode('arm_firstname_lastname', array($this, 'arm_firstname_lastname_func'));
            add_shortcode('arm_user_plan', array($this, 'arm_user_plan_func'));
            add_shortcode('arm_usermeta', array($this, 'arm_usermeta_func'));
            add_shortcode('arm_user_badge', array($this, 'arm_user_badge_func'));
            add_shortcode('arm_user_planinfo', array($this, 'arm_user_planinfo_func'));
            add_shortcode('arm_purchased_paid_post_list', array($this, 'arm_membership_detail_shortcode_func'));
            add_shortcode('arm_paid_post_member_transaction', array($this, 'arm_member_transaction_func'));

            add_action('wp_ajax_arm_directory_paging_action', array($this, 'arm_directory_paging_action'));
            add_action('wp_ajax_nopriv_arm_directory_paging_action', array($this, 'arm_directory_paging_action'));
            add_action('wp_ajax_arm_transaction_paging_action', array($this, 'arm_transaction_paging_action'));
            add_action('wp_ajax_arm_close_account_form_submit_action', array($this, 'arm_close_account_form_action'));
            add_action('wp_ajax_arm_membership_paging_action', array($this, 'arm_membership_paging_action'));
            
            /* Add Buttons Into WordPress(TinyMCE) Editor */
            //add_action('admin_footer', array($this, 'arm_insert_shortcode_popup'));
            add_action('media_buttons', array($this, 'arm_insert_shortcode_button'), 20);
            //add_action('admin_init', array($this, 'arm_add_tinymce_styles'));
            add_action('admin_enqueue_scripts', array($this, 'arm_add_tinymce_styles'));
            /* Add Font Support Into WordPress(TinyMCE) Editor */
            add_filter('mce_buttons', array($this, 'arm_editor_mce_buttons'));
            add_filter('mce_buttons_2', array($this, 'arm_editor_mce_buttons_2'));
            add_filter('tiny_mce_before_init', array($this, 'arm_editor_font_sizes'));
            add_filter('arm_change_advanced_shortcode_names', array($this, 'arm_change_advanced_shortcode_functions'));
            add_filter('arm_change_armif_shortcode_before_displayed', array($this, 'arm_change_armif_shortcode_before_displayed_func'), 10, 2);
            add_filter('arm_change_armnotif_shortcode_before_displayed', array($this, 'arm_change_armnotif_shortcode_before_displayed_func'), 10, 2);
            /* Shortcode for Display Current User Login History */
        }
	
        function arm_directory_listby_select_func($arm_directory_option, $opts, $alphabaticalSortByTxt, $recentlyJoinedTxt, $armFilterSortByTxt) {

            global $arm_members_directory;
        
            if (!empty($opts['template_options']['sorting_fields']) && is_array($opts['template_options']['sorting_fields'])) {
                $armFormFields = $arm_members_directory->arm_template_profile_fields();
        
                foreach ($opts['template_options']['sorting_fields'] as $arm_profile_fields_key) {
                    if (isset($armFormFields[$arm_profile_fields_key])) {
                        $arm_profile_fields_key = strip_tags($arm_profile_fields_key);
                        $clean_label = strip_tags($armFormFields[$arm_profile_fields_key]['label']);
                        if ( $arm_profile_fields_key == 'display_name' ){
                            $clean_label = strip_tags($alphabaticalSortByTxt);
                        }
                        $arm_directory_option[$arm_profile_fields_key] = $clean_label;
                    }
                    else if ( $arm_profile_fields_key == 'login' ){
                        $clean_label = strip_tags($armFilterSortByTxt);
                        $arm_directory_option[$arm_profile_fields_key] = $clean_label;
                    }
                    else if ( $arm_profile_fields_key == 'user_registered' ){
                        $clean_label = strip_tags($recentlyJoinedTxt);
                        $arm_directory_option[$arm_profile_fields_key] = $clean_label;
                    }

                }
            }

            return $arm_directory_option;
        }

        function arm_change_armif_shortcode_before_displayed_func($content, $tag) {
            switch ($tag) {
                case 'is_post_type_archive':
                case 'is_page_template':
                    return "<td><code>do_shortcode('[armif <strong>" . $tag . "()</strong>] " . esc_html__('Content Goes Here', 'ARMember') . " [/armif]');</code></td>";
            }
            return $content;
        }

        function arm_change_armnotif_shortcode_before_displayed_func($content, $tag) {
            switch ($tag) {
                case 'is_post_type_archive':
                case 'is_page_template':
                    return "<td><code>do_shortcode('[armNotif <strong>" . $tag . "()</strong>] " . esc_html__('Content Goes Here', 'ARMember') . " [/armNotif]');</code></td>";
            }
            return $content;
        }

        function arm_change_advanced_shortcode_functions($function) {
            switch ($function) {
                case 'is_blog_index' :
                case 'is_home' :
                    return 'is_home';
                    break;

                case 'is_front_page':
                case 'is_home_page':
                    return 'is_front_page';
                    break;

                case 'is_single' :
                case 'is_single_post' :
                    return 'is_single';
                    break;

                case 'is_sticky' :
                case 'is_sticky_post' :
                    return 'is_sticky';
                    break;

                case 'is_author' :
                case 'author_archive' :
                    return 'is_author';
                    break;

                case 'user_can' :
                case 'is_user_can' :
                    return 'user_can';
                    break;

                case 'is_taxonomy' :
                case 'is_tax' :
                    return 'taxonomy_exists';
                    break;

                default:
                    return $function;
            }
            return $function;
        }

        function arm_build_armif_shortcodes() {
            $armif_shortcodes = array(
                'armif', '_armif', '__armif', '___armif', '____armif', '_____armif',
                '______armif', '_______armif', '________armif', '_________armif', '__________armif',
                'armIf', '_armIf', '__armIf', '___armIf', '____armIf', '_____armIf',
                '______armIf', '_______armIf', '________armIf', '_________armIf', '__________armIf',
            );
            foreach ($armif_shortcodes as $code) {
                add_shortcode($code, array($this, 'armif_shortcode_func'));
            }
        }

        function arm_build_armnotif_shortcodes() {
            $armnotif_shortcodes = array(
                'armNotif', '_armNotif', '__armNotif', '___armNotif', '____armNotif', '_____armNotif',
                '______armNotif', '_______armNotif', '________armNotif', '_________armNotif', '__________armNotif',
                'armNotIf', '_armNotIf', '__armNotIf', '___armNotIf', '____armNotIf', '_____armNotIf',
                '______armNotIf', '_______armNotIf', '________armNotIf', '_________armNotIf', '__________armNotIf',
            );
            foreach ($armnotif_shortcodes as $code) {
                add_shortcode($code, array($this, 'armnotif_shortcode_func'));
            }
        }

        function armif_shortcode_func($atts, $content, $shortcode) {
            $count = count($atts);
            $new_atts = '';
            for($i=0; $i<$count; $i++){
                $new_atts .=' '.$atts[$i];
            }
            global $wp, $wpdb, $ARMember, $arm_global_settings;
            $common_message = $arm_global_settings->common_message;
            $common_message = apply_filters('arm_modify_common_message_settings_externally', $common_message);

            $err_msg = $common_message['arm_armif_invalid_argument'];
            $err_msg = (!empty($err_msg)) ? $err_msg : esc_html__('Invalid Conditional argument(s).', 'ARMember');
            $shortcode_vars = array();
            $shortcode_vars = get_defined_vars();
            $arm_allow_tags = array(
                'is_home', 'is_front_page', 'is_admin', 'is_network_admin', 'is_blog_admin', 'is_user_admin', 'is_single', 'is_sticky', 'is_post_type_archive', 'is_page', 'is_page_template', 'is_category', 'is_tag', 'has_tag', 'is_tax', 'term_exists', 'is_author', 'is_archive', 'is_search', 'is_singular', 'is_main_query', 'is_feed', 'has_excerpt', 'has_nav_menu', 'in_the_loop', 'is_rtl', 'is_multisite', 'is_main_site', 'is_super_admin', 'is_user_logged_in', 'is_plugin_active', 'is_plugin_inactive', 'has_post_thumbnail', 'user_can', 'current_user_can', 'current_user_can_for_blog', 'check_user_meta', 'is_user_id', 'is_username', 'taxonomy_exists',
            );
            $arm_allow_tags = apply_filters('arm_armif_shortcode_allow_tags', $arm_allow_tags);

            $atts = $new_atts;
            $attr = $arm_global_settings->trim_qts_deep((array) $atts);
            $logicals = array();
            foreach ($attr as $attr_key => $attr_value) {
                if (preg_match('/(is_plugin_active|is_plugin_inactive)/', $attr_value)) {
                    include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
                }
                /**
                 * It's NOT possible to mix logic. You MUST stick to one type of logic or another.
                 */
                if (preg_match('/^(&&|&amp;&amp;|&#038;&#038;|AND|\|\||OR|[\!\=\<\>]+)$/i', $attr_value)) {
                    /* Stick with AND/OR. Ampersands are corrupted by the Visual Editor. */
                    $logicals[] = strtolower($attr_value);
                    unset($attr[$attr_key]); /* ^ Detect logic here. We'll use the first key #0. */
                    if (preg_match('/^[\!\=\<\>]+$/i', $attr_value)) {
                        return esc_html__('Simple Conditionals cannot process operators like', 'ARMember') . ' ( == != <> ). ' . esc_html__('Please use Advanced (PHP) Conditionals instead.', 'ARMember');
                    }
                }
            }
            if (!empty($logicals) && is_array($logicals) && count(array_unique($logicals)) > 1) {
                return do_shortcode(apply_filters('armif_shortcode_content', '', get_defined_vars()));
            }
            $conditional_logic = (!empty($logicals) && is_array($logicals) && preg_match('/^(\|\||OR)$/i', $logicals[0])) ? 'OR' : 'AND';
            if ($conditional_logic === 'AND') {
                $is_failed = FALSE;
                foreach ($attr as $attr_value) {
                    if (preg_match('/^(\!?)(.+?)(\()(.*?)(\))$/', $attr_value, $m) && ($exclamation = $m[1]) !== 'nill' && ($function = $m[2]) && ($attr_args = preg_replace('/[' . "\r\n\t" . ']/', '', $m[4])) !== 'nill') {
                            if (!(preg_match('/[\$\(\)]/', $attr_args) || preg_match('/new[' . "\r\n\t" . '\s]/i', $attr_args))) {

                            if (is_array($args = preg_split('/[;,]+/', $attr_args, 0, PREG_SPLIT_NO_EMPTY))) {
                                $function = apply_filters('arm_change_advanced_shortcode_names', trim($function)); 
                                if (in_array(strtolower($function), $arm_allow_tags)) {
                                    $test = ($exclamation) ? FALSE : TRUE;
                                    if (!function_exists('check_user_meta')) {

                                        function check_user_meta($meta_key = '', $meta_value = '', $operator = 'EQUALSTO_N', $user_id = '') {

                                            if (!is_user_logged_in() && $user_id == '') {
                                                return false;
                                            }
                                            if ($user_id == '') {
                                                $user_id = get_current_user_id();
                                            }

                                            if ($operator == '' || $operator == null) {
                                                $operator = 'EQUALSTO_N';
                                            }

                                            $meta_key = trim($meta_key);
                                            $meta_value = trim($meta_value);
                                            $operator = trim($operator);
                                            $user_id = trim($user_id);

                                            $meta_key = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $meta_key);
                                            $operator = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $operator);
                                            $user_id = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $user_id);



                                            $operator = strtolower($operator);
                                            $meta_value = ltrim($meta_value, '"');
                                            $meta_value = rtrim($meta_value, '"');
                                            $meta_value = ltrim($meta_value, "'");
                                            $meta_value = rtrim($meta_value, "'");
                                            $flag = false;

                                            if (($meta_key == '' && $meta_value == '') || $meta_key == '') {
                                                return false;
                                            }



                                            $user_meta_value = arm_get_user_meta($user_id, $meta_key, true);

                                            if ($operator == 'equalsto_s') {
                                                if ($user_meta_value == $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'equalsto_n') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value == $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'notequalsto_n') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value != $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'notequalsto_s') {
                                                if ($user_meta_value != $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'greaterthan') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value > $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'lessthan') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value < $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'greaterthanequalsto') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value >= $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'lessthanequalsto') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value <= $meta_value) {
                                                    $flag = true;
                                                }
                                            }

                                            return $flag;
                                        }

                                    }

                                    if (!function_exists('is_user_id')) {

                                        function is_user_id($user_id = '') {

                                            $user_id = trim($user_id);

                                            $user_id = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $user_id);

                                            if (!is_user_logged_in() || $user_id == '') {
                                                return false;
                                            }
                                            $flag1 = false;
                                            $current_user_id = get_current_user_id();

                                            if (trim($user_id) == $current_user_id) {

                                                $flag1 = true;
                                            }

                                            return $flag1;
                                        }

                                    }
                                    if (!function_exists('is_username')) {

                                        function is_username($user_name = '') {

                                            $user_name = trim($user_name);

                                            $user_name = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $user_name);


                                            $user_name = ltrim($user_name, '"');

                                            if (!is_user_logged_in() || $user_name == '') {
                                                return false;
                                            }
                                            $flag1 = false;
                                            $current_user_info = wp_get_current_user();

                                            if (trim($user_name) == $current_user_info->user_login) {

                                                $flag1 = true;
                                            }

                                            return $flag1;
                                        }

                                    }
                                    if (preg_match('/^\{(.*?)\}$/', $attr_args)) {
                                        if ($test === TRUE && !call_user_func($function, $args)) {
                                            $is_failed = TRUE;
                                            break;
                                        } else if ($test === FALSE && call_user_func($function, $args)) {
                                            $is_failed = TRUE;
                                            break;
                                        }
                                    } else if (empty($args)) {
                                        if ($test === TRUE && !call_user_func($function)) {
                                            $is_failed = TRUE;
                                            break;
                                        } else if ($test === FALSE && call_user_func($function)) {
                                            $is_failed = TRUE;
                                            break;
                                        }
                                    } else if ($test === TRUE && !call_user_func_array($function, $args)) {
                                        $is_failed = TRUE;
                                        break;
                                    } else if ($test === FALSE && call_user_func_array($function, $args)) {
                                        $is_failed = TRUE;
                                        break;
                                    }
                                } else {
                                    return $err_msg;
                                }
                            } else {
                                return $err_msg;
                            }
                        } else {
                            return $err_msg;
                        }
                    } else {
                        return $err_msg;
                    }
                }
                $content = ($is_failed) ? '' : $content;
                if ($content) {
                    $content = $arm_global_settings->trim_html($content);
                }
                return do_shortcode(apply_filters('armif_shortcode_content', $content, get_defined_vars()));
            } else if ($conditional_logic === 'OR') {
                $is_succeeded = FALSE;
                foreach ($attr as $attr_value) {
                    if (preg_match('/^(\!?)(.+?)(\()(.*?)(\))$/', $attr_value, $m) && ($exclamation = $m[1]) !== 'nill' && ($function = $m[2]) && ($attr_args = preg_replace('/[' . "\r\n\t" . '\s]/', '', $m[4])) !== 'nill') {
                        if (!(preg_match('/[\$\(\)]/', $attr_args) || preg_match('/new[' . "\r\n\t" . '\s]/i', $attr_args))) {
                            if (is_array($args = preg_split('/[;,]+/', $attr_args, 0, PREG_SPLIT_NO_EMPTY))) {
                                if (in_array(strtolower($function), $arm_allow_tags)) {
                                    $test = ($exclamation) ? FALSE : TRUE;
                                    if (preg_match('/^\{(.*?)\}$/', $attr_args)) {
                                        if ($test === TRUE && call_user_func($function, $args)) {
                                            $is_succeeded = TRUE;
                                            break;
                                        } else if ($test === FALSE && !call_user_func($function, $args)) {
                                            $is_succeeded = TRUE;
                                            break;
                                        }
                                    } else if (empty($args)) {
                                        if ($test === TRUE && call_user_func($function)) {
                                            $is_succeeded = TRUE;
                                            break;
                                        } else if ($test === FALSE && !call_user_func($function)) {
                                            $is_succeeded = TRUE;
                                            break;
                                        }
                                    } else if ($test === TRUE && call_user_func_array($function, $args)) {
                                        $is_succeeded = TRUE;
                                        break;
                                    } else if ($test === FALSE && !call_user_func_array($function, $args)) {
                                        $is_succeeded = TRUE;
                                        break;
                                    }
                                } else {
                                    return $err_msg;
                                }
                            } else {
                                return $err_msg;
                            }
                        } else {
                            return $err_msg;
                        }
                    } else {
                        return $err_msg;
                    }
                }
                $content = ($is_succeeded) ? $content : '';
                if ($content) {
                    $content = $arm_global_settings->trim_html($content);
                }
                return do_shortcode(apply_filters('armif_shortcode_content', $content, get_defined_vars()));
            }
            return do_shortcode(apply_filters('armif_shortcode_content', '', get_defined_vars()));
        }

        function armnotif_shortcode_func($atts, $content, $shortcode) {
            $count = count($atts);
           
            $new_atts = '';
            for($i=0; $i<$count; $i++){
                $new_atts .=' '.$atts[$i];
            }
            global $wp, $wpdb, $ARMember, $arm_global_settings;
            $common_message = $arm_global_settings->common_message;
            $common_message = apply_filters('arm_modify_common_message_settings_externally', $common_message);

            $err_msg = $common_message['arm_armif_invalid_argument'];
            $err_msg = (!empty($err_msg)) ? $err_msg : esc_html__('Invalid Conditional argument(s).', 'ARMember');
            $shortcode_vars = array();
            $shortcode_vars = get_defined_vars();
            $arm_allow_tags = array(
                'is_home', 'is_front_page', 'is_admin', 'is_network_admin', 'is_blog_admin', 'is_user_admin', 'is_single', 'is_sticky', 'is_post_type_archive', 'is_page', 'is_page_template', 'is_category', 'is_tag', 'has_tag', 'is_tax', 'term_exists', 'is_author', 'is_archive', 'is_search', 'is_singular', 'is_main_query', 'is_feed', 'has_excerpt', 'has_nav_menu', 'in_the_loop', 'is_rtl', 'is_multisite', 'is_main_site', 'is_super_admin', 'is_user_logged_in', 'is_plugin_active', 'is_plugin_inactive', 'has_post_thumbnail', 'user_can', 'current_user_can', 'current_user_can_for_blog', 'check_user_meta', 'is_user_id', 'is_username', 'taxonomy_exists',
            );
            $arm_allow_tags = apply_filters('arm_armif_shortcode_allow_tags', $arm_allow_tags);

            $atts = $new_atts;
            $attr = $arm_global_settings->trim_qts_deep((array) $atts);
            $logicals = array();

            foreach ($attr as $attr_key => $attr_value) {
                if (preg_match('/(is_plugin_active|is_plugin_inactive)/', $attr_value)) {
                    include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
                }
                /**
                 * It's NOT possible to mix logic. You MUST stick to one type of logic or another.
                 */
                if (preg_match('/^(&&|&amp;&amp;|&#038;&#038;|AND|\|\||OR|[\!\=\<\>]+)$/i', $attr_value)) {
                    /* Stick with AND/OR. Ampersands are corrupted by the Visual Editor. */
                    $logicals[] = strtolower($attr_value);
                    unset($attr[$attr_key]); /* ^ Detect logic here. We'll use the first key #0. */
                    if (preg_match('/^[\!\=\<\>]+$/i', $attr_value)) {
                        return esc_html__('Simple Conditionals cannot process operators like', 'ARMember') . ' ( == != <> ). ' . esc_html__('Please use Advanced (PHP) Conditionals instead.', 'ARMember');
                    }
                }
            }
            if (!empty($logicals) && is_array($logicals) && count(array_unique($logicals)) > 1) {
                return do_shortcode(apply_filters('armif_shortcode_content', '', get_defined_vars()));
            }

            $conditional_logic = (!empty($logicals) && is_array($logicals) && preg_match('/^(\|\||OR)$/i', $logicals[0])) ? 'OR' : 'AND';

            if ($conditional_logic === 'AND') {
                $is_failed = FALSE;
                foreach ($attr as $attr_value) {
                    if (preg_match('/^(\!?)(.+?)(\()(.*?)(\))$/', $attr_value, $m) && ($exclamation = $m[1]) !== 'nill' && ($function = $m[2]) && ($attr_args = preg_replace('/[' . "\r\n\t" . ']/', '', $m[4])) !== 'nill') {

                        if (!(preg_match('/[\$\(\)]/', $attr_args) || preg_match('/new[' . "\r\n\t" . '\s]/i', $attr_args))) {
                            if (is_array($args = preg_split('/[;,]+/', $attr_args, 0, PREG_SPLIT_NO_EMPTY))) {

                                $function = apply_filters('arm_change_advanced_shortcode_names', trim($function));
                                if (in_array(strtolower($function), $arm_allow_tags)) {
                                    $test = ($exclamation) ? FALSE : TRUE;
                                    if (!function_exists('check_user_meta')) {

                                        function check_user_meta($meta_key = '', $meta_value = '', $operator = 'EQUALSTO_N', $user_id = '') {

                                            if (!is_user_logged_in() && $user_id == '') {
                                                return false;
                                            }
                                            if ($user_id == '') {
                                                $user_id = get_current_user_id();
                                            }

                                            if ($operator == '' || $operator == null) {
                                                $operator = 'EQUALSTO_N';
                                            }

                                            $meta_key = trim($meta_key);
                                            $meta_value = trim($meta_value);
                                            $operator = trim($operator);
                                            $user_id = trim($user_id);

                                            $meta_key = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $meta_key);
                                            $operator = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $operator);
                                            $user_id = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $user_id);



                                            $operator = strtolower($operator);
                                            $meta_value = ltrim($meta_value, '"');
                                            $meta_value = rtrim($meta_value, '"');
                                            $meta_value = ltrim($meta_value, "'");
                                            $meta_value = rtrim($meta_value, "'");
                                            $flag = false;

                                            if (($meta_key == '' && $meta_value == '') || $meta_key == '') {
                                                return false;
                                            }

                                            $user_meta_value = arm_get_user_meta($user_id, $meta_key, true);

                                            if ($operator == 'equalsto_s') {
                                                if ($user_meta_value == $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'equalsto_n') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value == $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'notequalsto_n') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value != $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'notequalsto_s') {
                                                if ($user_meta_value != $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'greaterthan') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value > $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'lessthan') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value < $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'greaterthanequalsto') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value >= $meta_value) {
                                                    $flag = true;
                                                }
                                            } else if ($operator == 'lessthanequalsto') {
                                                if (!is_numeric($meta_value) || !is_numeric($user_meta_value)) {
                                                    return false;
                                                }

                                                if ($user_meta_value <= $meta_value) {
                                                    $flag = true;
                                                }
                                            }

                                            return $flag;
                                        }
                                    }

                                    if (!function_exists('is_user_id')) {

                                        function is_user_id($user_id = '') {

                                            $user_id = trim($user_id);

                                            $user_id = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $user_id);

                                            if (!is_user_logged_in() || $user_id == '') {
                                                return true;
                                            }
                                            $flag1 = false;
                                            $current_user_id = get_current_user_id();

                                            if (trim($user_id) == $current_user_id) {

                                                $flag1 = true;
                                            }

                                            return $flag1;
                                        }
                                    }

                                    if (!function_exists('is_username')) {

                                        function is_username($user_name = '') {

                                            $user_name = trim($user_name);

                                            $user_name = preg_replace('/^(\'(.*)\'|"(.*)")$/', '$2$3', $user_name);


                                            $user_name = ltrim($user_name, '"');

                                            if (!is_user_logged_in() || $user_name == '') {
                                                return true;
                                            }
                                            $flag1 = false;
                                            $current_user_info = wp_get_current_user();

                                            if (trim($user_name) == $current_user_info->user_login) {

                                                $flag1 = true;
                                            }

                                            return $flag1;
                                        }

                                    }
                                    if (preg_match('/^\{(.*?)\}$/', $attr_args)) {

                                        if ($test === TRUE && !call_user_func($function, $args)) {

                                            $is_failed = TRUE;
                                            break;
                                        } else if ($test === FALSE && call_user_func($function, $args)) {
                                            $is_failed = TRUE;
                                            break;
                                        }
                                    } else if (empty($args)) {

                                        if ($test === TRUE && !call_user_func($function)) {
                                            $is_failed = TRUE;
                                            break;
                                        } else if ($test === FALSE && call_user_func($function)) {
                                            $is_failed = TRUE;
                                            break;
                                        }
                                    } else if ($test === TRUE && !call_user_func_array($function, $args)) {

                                        $is_failed = TRUE;
                                        break;
                                    } else if ($test === FALSE && call_user_func_array($function, $args)) {
                                        $is_failed = TRUE;
                                        break;
                                    }
                                } else {
                                    return $err_msg;
                                }
                            } else {
                                return $err_msg;
                            }
                        } else {
                            return $err_msg;
                        }
                    } else {
                        return $err_msg;
                    }
                }

                $content = ($is_failed) ? $content : '';
                if ($content) {
                    $content = $arm_global_settings->trim_html($content);
                }
                return do_shortcode(apply_filters('armif_shortcode_content', $content, get_defined_vars()));
            } else if ($conditional_logic === 'OR') {
                $is_succeeded = FALSE;
                foreach ($attr as $attr_value) {
                    if (preg_match('/^(\!?)(.+?)(\()(.*?)(\))$/', $attr_value, $m) && ($exclamation = $m[1]) !== 'nill' && ($function = $m[2]) && ($attr_args = preg_replace('/[' . "\r\n\t" . '\s]/', '', $m[4])) !== 'nill') {
                        if (!(preg_match('/[\$\(\)]/', $attr_args) || preg_match('/new[' . "\r\n\t" . '\s]/i', $attr_args))) {
                            if (is_array($args = preg_split('/[;,]+/', $attr_args, 0, PREG_SPLIT_NO_EMPTY))) {
                                if (in_array(strtolower($function), $arm_allow_tags)) {
                                    $test = ($exclamation) ? FALSE : TRUE;
                                    if (preg_match('/^\{(.*?)\}$/', $attr_args)) {
                                        if ($test === TRUE && call_user_func($function, $args)) {
                                            $is_succeeded = TRUE;
                                            break;
                                        } else if ($test === FALSE && !call_user_func($function, $args)) {
                                            $is_succeeded = TRUE;
                                            break;
                                        }
                                    } else if (empty($args)) {
                                        if ($test === TRUE && call_user_func($function)) {
                                            $is_succeeded = TRUE;
                                            break;
                                        } else if ($test === FALSE && !call_user_func($function)) {
                                            $is_succeeded = TRUE;
                                            break;
                                        }
                                    } else if ($test === TRUE && call_user_func_array($function, $args)) {
                                        $is_succeeded = TRUE;
                                        break;
                                    } else if ($test === FALSE && !call_user_func_array($function, $args)) {
                                        $is_succeeded = TRUE;
                                        break;
                                    }
                                } else {
                                    return $err_msg;
                                }
                            } else {
                                return $err_msg;
                            }
                        } else {
                            return $err_msg;
                        }
                    } else {
                        return $err_msg;
                    }
                }
                $content = ($is_succeeded) ? '' : $content;
                if ($content) {
                    $content = $arm_global_settings->trim_html($content);
                }

                return do_shortcode(apply_filters('armif_shortcode_content', $content, get_defined_vars()));
            }
            return do_shortcode(apply_filters('armif_shortcode_content', '', get_defined_vars()));
        }

        function armif_shortcode_tags_details() {
            $armif_tags = array(
                'is_blog_index' => array('desc' => esc_html__('Checks if the current page is blog posts index, then content between shortcode will be executed.', 'ARMember')),
                'is_home_page' => array('desc' => esc_html__('Checks if the current page/post is Home page of site, then content between shortcode will be executed.', 'ARMember')),
                'is_single_post' => array(
                    'desc' => esc_html__('Checks if the current post is post view/detail page, content between shortcode will be executed.', 'ARMember') . "<br/>" . esc_html__(" You can use post_id, slug as shortcode argument to check post detail/view page is executed.", 'ARMember'),
                    'args' => array(
                        'is_single_post($post_id)',
                        'is_single_post($slug)',
                    ),
                ),
                'is_sticky_post' => array('desc' => esc_html__('Checks if the current post is a Sticky Post meaning the "Stick this post to the front page" check box has been checked for the post, content between shortcode will be executed.', 'ARMember'), 'args' => array('is_sticky_post($post_id)')),
                'is_post_type_archive' => array('desc' => esc_html__('Checks if the query is for an archive page of a given post type(s), then content between shortcode will be executed.', 'ARMember'), 'args' => array('is_post_type_archive($post_types)', 'is_post_type_archive($post_types_array)')),
                'is_page' => array(
                    'desc' => esc_html__('Checks if Pages are being displayed, then content between shortcode will be executed.', 'ARMember') . "<br/>" . esc_html__("If you are using it from the theme template then make sure it should be placed BEFORE loop otherwise it wont work.", 'ARMember'),
                    'args' => array(
                        'is_page($post_id)',
                        'is_page($slug)',
                    ),
                ),
                'is_category' => array(
                    'desc' => esc_html__('Checks if a Category archive page is being displayed, then content between shortcode will be executed.', 'ARMember'),
                    'args' => array(
                        'is_category($category_id)',
                        'is_category($slug)',
                    ),
                ),
                'is_tag' => array(
                    'desc' => esc_html__('Checks if a Tag archive page is being displayed, then content between shortcode will be executed.', 'ARMember'),
                    'args' => array(
                        'is_tag($tag_id)',
                        'is_tag($slug)',
                    ),
                ),
                'has_tag' => array(
                    'desc' => esc_html__("Check if the current post has any of the given tags, then content between shortcode will be executed. If no tags are given, determines if post has any tags.", 'ARMember'),
                    'args' => array(
                        'has_tag($tag_id)',
                        'has_tag($slug)',
                    ),
                ),
                'is_taxonomy' => array(
                    'desc' => esc_html__('Checks if a custom taxonomy archive page is being displayed, then content between shortcode will be executed. If the $taxonomy parameter is specified, this function will additionally check if the query is for that specific taxonomy. Note that', 'ARMember') . ' is_taxonomy() returns false ' . esc_html__('on category archives and tag archives.', 'ARMember'),
                    'args' => array('is_taxonomy($taxonomy)', 'is_taxonomy($taxonomy,$term)')
                ),
                'author_archive' => array(
                    'desc' => esc_html__('Checks if an Author archive page is being displayed, then content between shortcode will be executed.', 'ARMember'),
                    'args' => array('author_archive($author_id)', 'author_archive($nickname)')
                ),
                'is_archive' => array('desc' => esc_html__('Checks if any type of Archive page is being displayed, then content between shortcode will be executed.', 'ARMember') . "<br/>" . esc_html__('An Archive is a Category, Tag, Author or a Date based pages.', 'ARMember')),
                'is_search' => array('desc' => esc_html__('Checks if search result page archive is being displayed, then content between shortcode will be executed.', 'ARMember')),
                'is_rtl' => array('desc' => esc_html__('Checks if current locale is RTL (Right To Left script), then content between shortcode will be executed.', 'ARMember')),
                'is_multisite' => array('desc' => esc_html__('Checks if Multisite support is enabled, then content between shortcode will be executed.', 'ARMember')),
                'is_main_site' => array(
                    'desc' => esc_html__('Check if passed site is of main site, then content between shortcode will be executed.', 'ARMember'),
                    'args' => array('is_main_site($site_id)')
                ),
                'has_post_thumbnail' => array(
                    'desc' => esc_html__('Checks if a post has a Featured Image (formerly known as Post Thumbnail) attached or not, then content between shortcode will be executed.', 'ARMember'),
                    'args' => array('has_post_thumbnail($post_id)')
                ),
                'is_user_can' => array(
                    'desc' => esc_html__('Checks if a user has capability or role, then content between shortcode will be executed. Similar to current_user_can(), but this function takes a user ID as its first parameter.', 'ARMember'),
                    'args' => array(
                        'is_user_can($user_id,$capability)',
                    ),
                ),
                'current_user_can' => array(
                    'desc' => esc_html__('Checks if current user has capability or role, then content between shortcode will be executed.', 'ARMember'),
                    'args' => array('current_user_can($capability)')
                ),
                'current_user_can_for_blog' => array(
                    'desc' => esc_html__('Checks if current user has a capability or role for a given blog, then content between shortcode will be executed.', 'ARMember'),
                    'args' => array('current_user_can_for_blog($blog_id,$capability)')
                ),
                'check_user_meta' => array(
                    // 'Checks if user has correct meta_value based on operator, then content between shortcode will be executed. Default operator is EQUALSTO_N.
                    'desc' => sprintf(esc_html__('Checks if user has correct meta_value based on operator, then content between shortcode will be executed. Default operator is EQUALSTO_N, %sS = String Comparision,%s N = Numeric Comparision %s Last argument $user_id is optional argument, if you will not pass any user id then it will check for current user.', 'ARMember'),"<br/>","<br/>","<br/>"), //phpcs:ignore
                    'args' => array(
                        'check_user_meta($meta_key,$value,"EQUALSTO_S",$user_id)',
                        'check_user_meta($meta_key,$value,"EQUALSTO_N",$user_id)',
                        'check_user_meta($meta_key,$value,"NOTEQUALSTO_S",$user_id)',
                        'check_user_meta($meta_key,$value,"NOTEQUALSTO_N",$user_id)',
                        'check_user_meta($meta_key,$value,"GREATERTHAN",$user_id)',
                        'check_user_meta($meta_key,$value,"LESSTHAN",$user_id)',
                        'check_user_meta($meta_key,$value,"GREATERTHANEQUALSTO",$user_id)',
                        'check_user_meta($meta_key,$value,"LESSTHANEQUALSTO",$user_id)')
                ),
                'is_user_id' => array(
                    'desc' => esc_html__('Checks if the current user ID matches $user_id , then content between shortcode will be executed. Shortcode won\'t work if $user_id parameter is not given.', 'ARMember'),
                    'args' => array(
                        'is_user_id($user_id)',
                    ),
                ),
                'is_username' => array(
                    'desc' => esc_html__('Checks if the current user name matches $user_name , then content between shortcode will be executed. Shortcode won\'t work if $username parameter is not given.', 'ARMember'),
                    'args' => array(
                        'is_username($username)',
                    ),
                ),
            );

            return $armif_tags;
        }

        function arm_plan_shortcode_func($atts, $content, $tag) {
            if (current_user_can('administrator')) {
                return do_shortcode($content);
            }
            global $wp, $wpdb, $current_user, $arm_errors, $ARMember, $arm_global_settings, $arm_subscription_plans;
            /* ---------------------/.Begin Set Shortcode Attributes--------------------- */
            $defaults = array(
                'id' => 0,
                'message' => '',
            );
            /* Extract Shortcode Attributes */
            $opts = shortcode_atts($defaults, $atts, $tag);
            $opts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $opts ); //phpcs:ignore
            extract($opts);
            /* ---------------------/.End Set Shortcode Attributes--------------------- */
            if (!empty($id) && $id != 0) {
                $user_id = get_current_user_id();
                if (!empty($user_id) && $user_id != 0) {
                    $user_plans = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                    $user_plans = !empty($user_plans) ? $user_plans : array();
                    if (in_array($id, $user_plans)) {
                        return do_shortcode($content);
                    }
                }
            }

            return $message;
        }

        function arm_plan_not_shortcode_func($atts, $content, $tag) {
            if (current_user_can('administrator')) {
                return do_shortcode($content);
            }
            global $wp, $wpdb, $current_user, $arm_errors, $ARMember, $arm_global_settings, $arm_subscription_plans;
            /* ---------------------/.Begin Set Shortcode Attributes--------------------- */
            $defaults = array(
                'id' => 0,
                'message' => '',
            );
            /* Extract Shortcode Attributes */
            $opts = shortcode_atts($defaults, $atts, $tag);
            $opts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $opts ); //phpcs:ignore
            extract($opts);
            /* ---------------------/.End Set Shortcode Attributes--------------------- */
            if (!empty($id) && $id != 0) {
                $user_id = get_current_user_id();
                if (!empty($user_id) && $user_id != 0) {
                    $user_plans = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                    $user_plans = !empty($user_plans) ? $user_plans : array();
                    if (!in_array($id, $user_plans)) {
                        return do_shortcode($content);
                    }
                }
            }
            return $message;
        }

        function arm_restrict_content_shortcode_func($atts, $content, $tag) {
            global $ARMember,$arm_restriction;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            /* ---------------------/.Begin Set Shortcode Attributes--------------------- */
            $defaults = array(
                'type' => 'hide', /* Shortcode behaviour type */
                'plan' => '', /* Plan Id or comma separated plan ids. */
            );
            $defaults = apply_filters('arm_modify_restrict_content_shortcode_defaults', $defaults); //phpcs:ignore
	    
            /* Extract Shortcode Attributes */
            $opts = shortcode_atts($defaults, $atts, $tag);
            $opts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $opts ); //phpcs:ignore
            extract($opts);
            /* ---------------------/.End Set Shortcode Attributes--------------------- */
            global $wp, $wpdb, $current_user, $arm_errors, $ARMember, $arm_global_settings, $arm_subscription_plans;
            $main_content = $else_content = NULL;
            $else_tag = '[armelse]';
            if (strpos($content, $else_tag) !== FALSE) {
                list($main_content, $else_content) = explode($else_tag, $content, 2);
            } else {
                $main_content = $content;
            }
            /* Always Display Content For Admins */
            if (current_user_can('administrator')) {
                return do_shortcode($main_content);
            }

            $hasaccess = FALSE;
            $hasaccess = $arm_restriction->arm_check_content_hasaccess($plan, $type); //check the member has access or not.
            $hasaccess = apply_filters('arm_restrict_content_shortcode_hasaccess', $hasaccess, $opts);           
            if ($hasaccess) {
                $main_content = apply_filters('arm_modify_restrict_content_shortcode_external', $main_content,$else_content, $opts,$hasaccess);
                return do_shortcode($main_content);
            } else {
                $else_content = apply_filters('arm_modify_restrict_content_shortcode_external', $else_content,$main_content, $opts,$hasaccess);
                return do_shortcode($else_content);
            }
        }

        function arm_if_user_in_trial_func($atts, $content, $tag) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            $main_content = $content;
            $else_content = NULL;
            /* Always Display Content For Admins */
            if (current_user_can('administrator')) {
                return do_shortcode($main_content);
            }

            $hasaccess = FALSE;
            if (is_user_logged_in()) {
                $current_user_id = get_current_user_id();
                $arm_user_plans = arm_get_user_meta($current_user_id, 'arm_user_plan_ids', true);

                $hasaccess = FALSE;
                if (!empty($arm_user_plans) && is_array($arm_user_plans)) {

                    foreach ($arm_user_plans as $arm_user_plan) {
                        /* Plans Section */
                        $planData = arm_get_user_meta($current_user_id, 'arm_user_plan_' . $arm_user_plan, true);
                        if (!empty($planData)) {
                            $planDetail = $planData['arm_current_plan_detail'];
                            if (!empty($planDetail)) {
                                $plan_info = new ARM_Plan(0);
                                $plan_info->init((object) $planDetail);
                            } else {
                                $plan_info = new ARM_Plan($arm_user_plan);
                            }
                            if ($plan_info->is_recurring()) {
                                $arm_is_trial = $planData['arm_is_trial_plan'];
                                if ($arm_is_trial == 1) {
                                    $arm_plan_trial_expiry_date = $planData['arm_trial_end'];
                                    if ($arm_plan_trial_expiry_date != '') {
                                        $now = current_time('timestamp');
                                        if ($now <= $arm_plan_trial_expiry_date) {
                                            $hasaccess = TRUE;
                                            break;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
            $main_content = apply_filters('arm_is_user_in_trial_shortcode_content', $main_content);
            $else_content = apply_filters('arm_is_user_in_trial_shortcode_else_content', $else_content);
            $hasaccess = apply_filters('arm_is_user_in_trial_shortcode_hasaccess', $hasaccess);
            if ($hasaccess) {
                return do_shortcode($main_content);
            } else {
                return do_shortcode($else_content);
            }
        }

        function arm_not_if_user_in_trial_func($atts, $content, $tag) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            $main_content = $content;
            $else_content = NULL;
            /* Always Display Content For Admins */
            if (current_user_can('administrator')) {
                return do_shortcode($main_content);
            }
            $hasaccess = FALSE;
            if (is_user_logged_in()) {
                $current_user_id = get_current_user_id();
                $arm_user_plans = arm_get_user_meta($current_user_id, 'arm_user_plan_ids', true);

                if (!empty($arm_user_plans) && is_array($arm_user_plans)) {
                    foreach ($arm_user_plans as $arm_user_plan) {
                        $hasaccess = FALSE;
                        /* Plans Section */
                        $planData = arm_get_user_meta($current_user_id, 'arm_user_plan_' . $arm_user_plan, true);
                        $planDetail = $planData['arm_current_plan_detail'];
                        if (!empty($planDetail)) {
                            $plan_info = new ARM_Plan(0);
                            $plan_info->init((object) $planDetail);
                        } else {
                            $plan_info = new ARM_Plan($arm_user_plan);
                        }
                        if ($plan_info->is_recurring()) {
                            $arm_is_trial = $planData['arm_is_trial_plan'];
                            if ($arm_is_trial == 1) {
                                $arm_plan_trial_expiry_date = $planData['arm_trial_end'];
                                if ($arm_plan_trial_expiry_date != '') {
                                    $now = current_time('timestamp');
                                    if ($now > $arm_plan_trial_expiry_date) {
                                        $hasaccess = TRUE;
                                    }
                                }
                            } else {
                                $hasaccess = TRUE;
                            }
                        } else {
                            $hasaccess = TRUE;
                        }

                        if ($hasaccess == FALSE) {
                            break;
                        }
                    }
                } else {
                    $hasaccess = TRUE;
                }
            }


            $main_content = apply_filters('arm_not_is_user_in_trial_shortcode_content', $main_content);
            $else_content = apply_filters('arm_not_is_user_in_trial_shortcode_else_content', $else_content);
            $hasaccess = apply_filters('arm_not_is_user_in_trial_shortcode_hasaccess', $hasaccess);
            if ($hasaccess) {
                return do_shortcode($main_content);
            } else {
                return do_shortcode($else_content);
            }
        }

        function arm_content_shortcode_func($atts, $content, $tag) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            /* Always Display Content For Admins */
            if (current_user_can('administrator')) {
                return do_shortcode($content);
            }
            /* ---------------------/.Begin Set Shortcode Attributes--------------------- */
            $defaults = array(
                'plan' => 'all', /* Plan Id or comma separated plan ids. */
                'message' => '', /* Message for restricted area. */
            );
            /* Extract Shortcode Attributes */
            $opts = shortcode_atts($defaults, $atts, $tag);
            $opts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $opts ); //phpcs:ignore
            extract($opts);
            /* ---------------------/.End Set Shortcode Attributes--------------------- */
            global $wp, $wpdb, $current_user, $arm_errors, $ARMember, $arm_global_settings, $arm_subscription_plans;
            $hasaccess = TRUE;
            /* Check if User is logged in */
            if (is_user_logged_in()) {
                $user_id = $current_user->ID;
                $arm_user_plan = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                $arm_user_plan = !empty($arm_user_plan) ? $arm_user_plan : array();
                /* Plans Section */
                if (strpos($plan, ",")) {
                    $plans = explode(",", $plan);
                } else {
                    $plans = array($plan);
                }
                $return_array = array_intersect($arm_user_plan, $plans);
                if ($plan != 'all' && (!empty($plans) && empty($return_array))) {
                    $hasaccess = FALSE;
                }
            } else {
                $hasaccess = FALSE;
            }
            $hasaccess = apply_filters('arm_content_shortcode_hasaccess', $hasaccess);
            if ($hasaccess) {
                return do_shortcode($content);
            } else {
                return $message;
            }
        }

        function arm_not_login_content_shortcode_func($atts, $content, $tag) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            /* ---------------------/.Begin Set Shortcode Attributes--------------------- */
            /* Extract Shortcode Attributes */
            $opts = shortcode_atts(array('message' => ''), $atts, $tag);
            $opts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $opts ); //phpcs:ignore
            extract($opts);
            /* ---------------------/.End Set Shortcode Attributes--------------------- */
            if (!is_user_logged_in()) {
                $content = do_shortcode($content);
            } else {
                $content = $message;
            }
            return $content;
        }

        /**
         * Directory Template AJAX Pagination Content
         */
        function arm_directory_paging_action() {
            global $wpdb, $ARMember, $arm_global_settings, $arm_members_directory, $arm_members_class, $arm_capabilities_global, $arm_social_feature;
            if (isset($_POST['action']) && $_POST['action'] == 'arm_directory_paging_action' && $arm_social_feature->isSocialFeature ) { //phpcs:ignore
                $ARMember->arm_check_user_cap( '','0', '1' ); //phpcs:ignore --Reason:Verifying nonce
                unset($_POST['action']);//phpcs:ignore
                $content = '';
                if (!empty($_POST)) {//phpcs:ignore
                    if (isset($_POST['temp_data']) && !empty($_POST['temp_data'])) {//phpcs:ignore
                        $_POST['temp_data'] = sanitize_text_field( stripslashes($_POST['temp_data']) );//phpcs:ignore
                    }
                    $posted_data = array_map( array( $ARMember, 'arm_recursive_sanitize_data' ), $_POST );//phpcs:ignore
                    //if (isset($_POST['pagination']) && $_POST['pagination'] == 'infinite') {
                        $opts = $posted_data;
                        if ($opts['id'] == 'add' && !empty ($opts['is_preview'] ) && current_user_can( $arm_capabilities_global['arm_manage_member_templates']) ) {
                            $temp_data = arm_maybe_unserialize($opts['temp_data']);
                            $temp_data = (object) $temp_data;
                        } else {
                            $temp_data = $wpdb->get_row(  $wpdb->prepare("SELECT * FROM `" . $ARMember->tbl_arm_member_templates . "`  WHERE `arm_id`=%d AND `arm_type`=%s",$opts['id'],$opts['type']) );//phpcs:ignore --Reason $ARMember->tbl_arm_member_templates is a table name
                        }

                        if (!empty($temp_data)) {
                            $temp_data->arm_options = isset($temp_data->arm_options) ? arm_maybe_unserialize($temp_data->arm_options) : array();
                            $opts['template_options'] = $temp_data->arm_options;
                            $opts['current_page'] = (isset($opts['current_page'])) ? $opts['current_page'] : 1;
                            $opts['pagination'] = (isset($opts['template_options']['pagination'])) ? $opts['template_options']['pagination'] : 'numeric';
                            $opts['show_badges'] = (isset($opts['template_options']['show_badges']) && $opts['template_options']['show_badges'] == '1') ? true : false;
                            $opts['show_joining'] = (isset($opts['template_options']['show_joining']) && $opts['template_options']['show_joining'] == '1') ? true : false;
                            $opts['show_admin_users'] = (isset($opts['template_options']['show_admin_users']) && $opts['template_options']['show_admin_users'] == '1') ? true : false;

                            $content = $arm_members_directory->arm_get_directory_members($temp_data, $opts);
                        }
                    /*} else {
                        $shortcode_param = '';
                        foreach ($posted_data as $k => $v) {
                            $shortcode_param .= sanitize_text_field( $k )."='".sanitize_text_field( $v )."' ";
                        }

                        $content = do_shortcode("[arm_template $shortcode_param]");
                    }*/
                    echo do_shortcode($content);
                    exit;
                }
            }
        }

        function arm_template_shortcode_func($atts, $content, $tag, $template_data = '') {
            global $wpdb, $ARMember, $arm_global_settings, $arm_members_directory, $arm_members_class, $arm_social_feature, $arm_member_forms, $arm_capabilities_global, $is_multiple_membership_feature;
            
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            if (!$arm_social_feature->isSocialFeature) {
                return do_shortcode($content);
            }
            
            $common_messages = $arm_global_settings->common_message;
            $common_messages = apply_filters('arm_modify_common_message_settings_externally', $common_messages);

            $alphabaticalSortByTxt = (!empty($common_messages['directory_sort_by_alphabatically'])) ? $common_messages['directory_sort_by_alphabatically'] : esc_html__('Alphabetically', 'ARMember');
            $recentlyJoinedTxt = (!empty($common_messages['directory_sort_by_recently_joined'])) ? $common_messages['directory_sort_by_recently_joined'] : esc_html__('Recently Joined', 'ARMember');
            /* ---------------------/.Begin Set Shortcode Attributes./--------------------- */
            /* Extract Shortcode Attributes */
            $opts = shortcode_atts(array(
                'id' => '',
                'type' => '',
                'user_id' => 0,
                'template_id' => 0,
                'role' => 'all',
                'listof' => 'all',
                'search' => '',
                'orderby' => 'display_name',
                'order' => 'ASC',
                'current_page' => 1,
                'per_page' => 10,
                'pagination' => 'numeric',
                'sample' => false,
                'is_preview' => 0,
                'arm_directory_field_list' => '',
                'default_search_field' => '',
                'default_search_value' => '',
                'search_all_text_label' => esc_html__('All','ARMember'),
            ), $atts, $tag);
            $opts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $opts ); //phpcs:ignore
            extract($opts);

            $current_page = intval($current_page);
            $per_page = intval($per_page);
            $per_page = ($per_page > 0) ? $per_page : 10;
            
            $opts['listof'] = (!empty($opts['listof'])) ? $opts['listof'] : 'all';
            $opts['sample'] = ($opts['sample'] === 'true' || $opts['sample'] === '1') ? true : false;
            $opts['is_preview'] = ($opts['is_preview'] === 'true' || $opts['is_preview'] === '1') ? 1 : 0;
            /* ---------------------/.End Set Shortcode Attributes./--------------------- */
            $date_format = $arm_global_settings->arm_get_wp_date_format();
            $pd_templates = array();
            if (!empty($id) && !empty($type)) {
                $user_id = 0;
                if($type == 'profile'){
                    $current_user_info = false;
                    global $wp_query;
		    $reqUser = rawurldecode( $wp_query->get( 'arm_user' ) ); //phpcs:ignore
                    
                    if (empty($reqUser)) {
                        $reqUser = (isset($_REQUEST['arm_user']) && !empty($_REQUEST['arm_user'])) ? sanitize_text_field( $_REQUEST['arm_user'] ) : ''; //phpcs:ignore
                    }
		    $reqUser = sanitize_text_field( $reqUser );
                    if (!empty($reqUser)) {
                        $permalinkBase = isset($arm_global_settings->global_settings['profile_permalink_base']) ? $arm_global_settings->global_settings['profile_permalink_base'] : 'user_login';
                        if ($permalinkBase == 'user_login') {
                            $current_user_info = get_user_by('login', urldecode($reqUser));
                        } else {
                            $current_user_info = get_user_by('id', $reqUser);
                        }
                        if ($current_user_info !== false) {
                            $user_id = $current_user_info->ID;
                        } else {
                            return do_shortcode($content);
                        }
                    } else {
                        if (is_user_logged_in()) {
                            $user_id = get_current_user_id();
                            $current_user_info = get_user_by('id', $user_id);
                        } else {
                            return do_shortcode($content);
                        }
                    }
                    if($current_user_info!=false)
                    {
                        $arm_member_statuses = $wpdb->get_row( $wpdb->prepare("SELECT `arm_primary_status`, `arm_secondary_status` FROM `" . $ARMember->tbl_arm_members . "` WHERE `arm_user_id`=%d",$user_id) ); //phpcs:ignore --Reason $ARMember->tbl_arm_members is a table name
                        $arm_member_status = '';
                        if ($arm_member_statuses != null) {
                            $arm_member_status = $arm_member_statuses->arm_primary_status;
                            $arm_member_secondary_status = $arm_member_statuses->arm_secondary_status;

                            if (($arm_member_status == '2' && in_array($arm_member_secondary_status, array(0, 1))) || $arm_member_status == 4) {
                                $current_user_info = false;
                            }
                        }
                    }
                }
                
                $is_admin_user = $display_admin_user = 0;
                if( user_can($user_id,'administrator') ){
                    $is_admin_user = 1;
                }
                
                if ( $id == 'add' && !empty($is_preview) && !empty($template_data)) {
                    $temp_data = $template_data;
                } else {
                    if($type == 'profile'){
                        
                        $user_plans = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                        if(!empty($_REQUEST['action']) && $_REQUEST['action'] == "arm_template_preview"){ //phpcs:ignore
                            $ARMember->arm_check_user_cap($arm_capabilities_global['arm_manage_member_templates'], '1',1);//phpcs:ignore
                            $temp_id_admin = intval( $_REQUEST['temp_id'] );//phpcs:ignore
                        }else{
                            $temp_id_admin = $wpdb->get_row($wpdb->prepare('SELECT `arm_id` FROM `'. $ARMember->tbl_arm_member_templates.'` WHERE `arm_enable_admin_profile` = %d ORDER BY `arm_id` ASC LIMIT 1',1)); //phpcs:ignore --Reason $ARMember->tbl_arm_member_templates is a table name
                            $temp_id_admin = isset($temp_id_admin->arm_id) ? $temp_id_admin->arm_id : 0;
                        }

                        $admin_template_data = array();

                        if(!empty($template_id)) {
                            $id = $template_id;
                        }
                        
                        if(empty($user_plans) || $is_admin_user ){
                            if( $is_admin_user && isset($temp_id_admin) && $temp_id_admin > 0 && $temp_id_admin != '' ){
                                $temp_data = $wpdb->get_row($wpdb->prepare("SELECT * FROM `" . $ARMember->tbl_arm_member_templates . "` WHERE `arm_id`=%d AND `arm_type`=%s",$temp_id_admin,$type) );//phpcs:ignore --Reason $ARMember->tbl_arm_member_templates is a table name
                                $display_admin_user = 1;

                            } else {
                                $temp_data = $wpdb->get_row($wpdb->prepare("SELECT * FROM `" . $ARMember->tbl_arm_member_templates . "` WHERE `arm_id`=%d AND `arm_type`=%s",$id,$type) );//phpcs:ignore --Reason $ARMember->tbl_arm_member_templates is a table name
                            }                            
                        }else{
                            $user_plans_count = count($user_plans);
                            $user_suspended_planData = arm_get_user_meta($user_id, 'arm_user_suspended_plan_ids', true);
                            if($is_multiple_membership_feature->isMultipleMembershipFeature && $user_plans_count>1)
                            {
                                $user_plan_amount_check = 0;
                                $user_plan_id_check = "";
                                foreach($user_plans as $user_plan_key => $user_plan)
                                {
                                    $user_planData = arm_get_user_meta($user_id, 'arm_user_plan_' . $user_plan, true);
                                    $user_curPlanDetail = !empty($user_planData['arm_current_plan_detail']) ? $user_planData['arm_current_plan_detail'] : array();
                                    $arm_subscription_plan_amount = isset($user_curPlanDetail['arm_subscription_plan_amount']) ? $user_curPlanDetail['arm_subscription_plan_amount'] : '';
                                    if($arm_subscription_plan_amount>=$user_plan_amount_check)
                                    {
                                        $user_plan_amount_check = $arm_subscription_plan_amount;
                                        $user_plan_id_check = $arm_subscription_plan_amount;
                                        if($user_plan_key>0)
                                        {
                                            if(isset($user_plans[($user_plan_key-1)]))
                                            {
                                                unset($user_plans[($user_plan_key-1)]);
                                            }
                                        }
                                    }
                                }
                            }
                            $temp_count = 0;
                            foreach($user_plans as $user_plan){
                                if(empty($user_suspended_planData) || (!empty($user_suspended_planData) && !in_array($user_plan,$user_suspended_planData)) ){
                                    $temp_count = $wpdb->get_var( $wpdb->prepare("SELECT count(*) FROM `" . $ARMember->tbl_arm_member_templates . "` WHERE FIND_IN_SET(".$user_plan.", `arm_subscription_plan`) AND `arm_type`=%s",$type) ); //phpcs:ignore --Reason $ARMember->tbl_arm_member_templates is a table name
                                    if($temp_count > 0){
                                        $temp_data = $wpdb->get_row( $wpdb->prepare("SELECT * FROM `" . $ARMember->tbl_arm_member_templates . "`  WHERE FIND_IN_SET(".$user_plan.", `arm_subscription_plan`) AND `arm_type`=%s LIMIT 0,1",$type) ); //phpcs:ignore --Reason $ARMember->tbl_arm_member_templates is a table name
                                        break;
                                    }
                                }
                            }
                            
                            if($temp_count == 0){
                                $temp_data = $wpdb->get_row( $wpdb->prepare("SELECT * FROM `" . $ARMember->tbl_arm_member_templates . "` WHERE `arm_id`=%d AND `arm_type`=%s",$id,$type) );//phpcs:ignore --Reason $ARMember->tbl_arm_member_templates is a table name
                            }
                        }
                        
                        if (file_exists(MEMBERSHIP_VIEWS_DIR . '/templates/' . $temp_data->arm_slug.'.css')) {
                            wp_enqueue_style('arm_template_style_' . $temp_data->arm_slug, MEMBERSHIP_VIEWS_URL . '/templates/' . $temp_data->arm_slug . '.css', array(), MEMBERSHIP_VERSION);
                        }
                    }
                    else{
                       $temp_data = $wpdb->get_row( $wpdb->prepare("SELECT * FROM `" . $ARMember->tbl_arm_member_templates . "` WHERE `arm_id`=%d AND `arm_type`=%s",$id,$type)); //phpcs:ignore --Reason $ARMember->tbl_arm_member_templates is a table name
                    }
                }
                if (!empty($temp_data)) {
                 
                    $temp_data->arm_options = isset($temp_data->arm_options) ? arm_maybe_unserialize($temp_data->arm_options) : array();
                    $opts['template_options'] = $temp_data->arm_options;
                    $opts['pagination'] = (isset($opts['template_options']['pagination'])) ? $opts['template_options']['pagination'] : 'numeric';
                    $opts['per_page'] = (isset($opts['template_options']['per_page_users'])) ? $opts['template_options']['per_page_users'] : 10;
                    if($type=='directory')
                    {
                        wp_enqueue_script('arm_directory_templates_js');
                        $ARMember->enqueue_angular_script();
                        $opts['show_admin_users'] = (isset($opts['template_options']['show_admin_users']) && $opts['template_options']['show_admin_users'] == '1') ? true : false;
                    }
                    else{
                        $opts['show_admin_users'] = isset($display_admin_user) && $display_admin_user == 1 ? true : false;
                    }
                    $opts['show_badges'] = (isset($opts['template_options']['show_badges']) && $opts['template_options']['show_badges'] == '1') ? true : false;
                    $opts['show_joining'] = (isset($opts['template_options']['show_joining']) && $opts['template_options']['show_joining'] == '1') ? true : false;
                    $opts['profile_fields'] = (!empty($opts['template_options']['profile_fields'])) ? $opts['template_options']['profile_fields'] : array();
                    $_data = array();
                    $content = apply_filters('arm_change_content_before_display_profile_and_directory', $content, $opts);
                    $randomTempID = $id . '_' . arm_generate_random_code();

                    $ARMember->arm_session_start(true);
										
                    if($type=='directory'){
                        $content .= '<div class="arm_template_'.$temp_data->arm_slug.'_container arm_directory_template_container">';
                    }
                   
                    $content .= '<div class="arm_template_wrapper arm_template_wrapper_' . $id . ' arm_template_wrapper_' . $temp_data->arm_slug . '" data-random-id="' . esc_attr($randomTempID) . '">';

                    $all_global_settings = $arm_global_settings->arm_get_all_global_settings();
                    $general_settings = $all_global_settings['general_settings'];


                    $enable_crop = isset($general_settings['enable_crop']) ? $general_settings['enable_crop'] : 1;
                    $nonce = wp_create_nonce( 'arm_wp_nonce' );
                    $content .= '<input type="hidden" name="arm_wp_nonce" value="'.esc_attr($nonce).'"/>';
                    $content .='<input type="hidden" name="arm_wp_nonce_check" value="1">';
                    global $arm_is_enable_crop;
                    if($enable_crop && empty($arm_is_enable_crop)){
                        $arm_is_enable_crop = 1;
                        $content .='<div id="arm_crop_div_wrapper" class="arm_crop_div_wrapper" style="display:none;">';
                        $content .='<div id="arm_crop_div_wrapper_close" class="arm_clear_field_close_btn arm_popup_close_btn"></div>';
                        $content .='<div id="arm_crop_div"><img id="arm_crop_image" alt="" src="" style="max-width:100%;" data-rotate="0" /></div>';
                        $content .='<div class="arm_skip_avtr_crop_button_wrapper_admn arm_inht_front_usr_avtr">';
                        $content .='<button class="arm_crop_button arm_img_setting armhelptip tipso_style" title="' . esc_attr__('Crop', 'ARMember') . '" data-method="crop"><span class="armfa armfa-crop"></span></button>';
                        $content .='<button class="arm_clear_button arm_img_setting armhelptip tipso_style" title="' . esc_attr__('Clear', 'ARMember') . '" data-method="clear" style="display:none;"><span class="armfa armfa-times"></span></button>';
                        $content .='<button class="arm_zoom_button arm_zoom_plus arm_img_setting armhelptip tipso_style" data-method="zoom" data-option="0.1" title="' . esc_attr__('Zoom In', 'ARMember') . '"><span class="armfa armfa-search-plus"></span></button>';
                        $content .='<button class="arm_zoom_button arm_zoom_minus arm_img_setting armhelptip tipso_style" data-method="zoom" data-option="-0.1" title="' . esc_attr__('Zoom Out', 'ARMember') . '"><span class="armfa armfa-search-minus"></span></button>';
                        $content .='<button class="arm_rotate_button arm_img_setting armhelptip tipso_style" data-method="rotate" data-option="90" title="' . esc_attr__('Rotate', 'ARMember') . '"><span class="armfa armfa-rotate-right"></span></button>';
                        $content .='<button class="arm_reset_button arm_img_setting armhelptip tipso_style" title="' . esc_attr__('Reset', 'ARMember') . '" data-method="reset"><span class="armfa armfa-refresh"></span></button>';
                        $content .='<button id="arm_skip_avtr_crop_nav_front" class="arm_avtr_done_front">' . esc_html__('Done', 'ARMember') . '</button>';
                        $content .='</div>';
                        $content .='<p class="arm_discription">' . sprintf( esc_html__('(Use Cropper to set image and %suse mouse scroller for zoom image.)', 'ARMember'),'<br/>' ) . '</p>'; //phpcs:ignore
                        $content .='</div>';


                        $content .='<div id="arm_crop_cover_div_wrapper" class="arm_crop_cover_div_wrapper" style="display:none;">';
                        $content .='<div id="arm_crop_cover_div_wrapper_close" class="arm_clear_field_close_btn arm_popup_close_btn"></div>';
                        $content .='<div id="arm_crop_cover_div"><img id="arm_crop_cover_image" alt="" src="" style="max-width:100%;" data-rotate="0" /></div>';
                        $content .='<div class="arm_skip_cvr_crop_button_wrapper_admn arm_inht_front_usr_cvr">';
                        $content .='<button class="arm_crop_cover_button arm_img_cover_setting armhelptip tipso_style" title="' . esc_attr__('Crop', 'ARMember') . '" data-method="crop"><span class="armfa armfa-crop"></span></button>';
                        $content .='<button class="arm_clear_cover_button arm_img_cover_setting armhelptip tipso_style" title="' . esc_attr__('Clear', 'ARMember') . '" data-method="clear" style="display:none;"><span class="armfa armfa-times"></span></button>';
                        $content .='<button class="arm_zoom_cover_button arm_zoom_plus arm_img_cover_setting armhelptip tipso_style" data-method="zoom" data-option="0.1" title="' . esc_attr__('Zoom In', 'ARMember') . '"><span class="armfa armfa-search-plus"></span></button>';
                        $content .='<button class="arm_zoom_cover_button arm_zoom_minus arm_img_cover_setting armhelptip tipso_style" data-method="zoom" data-option="-0.1" title="' . esc_attr__('Zoom Out', 'ARMember') . '"><span class="armfa armfa-search-minus"></span></button>';
                        $content .='<button class="arm_rotate_cover_button arm_img_cover_setting armhelptip tipso_style" data-method="rotate" data-option="90" title="' . esc_attr__('Rotate', 'ARMember') . '"><span class="armfa armfa-rotate-right"></span></button>';
                        $content .='<button class="arm_reset_cover_button arm_img_cover_setting armhelptip tipso_style" title="' . esc_attr__('Reset', 'ARMember') . '" data-method="reset"><span class="armfa armfa-refresh"></span></button>';
                        $content .='<button id="arm_skip_cvr_crop_nav_front" class="arm_cvr_done_front">' . esc_html__('Done', 'ARMember') . '</button>';
                        $content .='</div>';
                        $content .='<p class="arm_discription">' . esc_html__('(Use Cropper to set image and use mouse scroller for zoom image.)', 'ARMember') . '</p>';
                        $content .='</div>';
                    }
                    if(!is_admin())
                    {
                        wp_register_style('arm_profile_dir_card_shortcode_css_'.$id,false,array(),MEMBERSHIP_VERSION);
                        wp_enqueue_style('arm_profile_dir_card_shortcode_css_'.$id);
                        if(wp_style_is('arm_profile_dir_card_shortcode_css_'.$id, 'enqueued'))
                        {
                            
                            $arm_template_style_css = $arm_members_directory->arm_template_style($id, $opts['template_options'],1, $temp_data->arm_slug);
                            wp_add_inline_style('arm_profile_dir_card_shortcode_css_'.$id,$arm_template_style_css);
                        }
                    }
                    else{
                        $content .= $arm_members_directory->arm_template_style($id, $opts['template_options'], 0, $temp_data->arm_slug);
                    }
                    $arm_profile_form_rtl = $arm_directory_form_rtl = '';
                    if (is_rtl()) {
                        $arm_profile_form_rtl = 'arm_profile_form_rtl';
                        $arm_directory_form_rtl = 'arm_directory_form_rtl';
                    }
                    $ARMember->set_front_css(2);
                    if ($type == 'profile') {
                        $content .= '<div class="arm_template_container arm_profile_container ' . esc_attr($arm_profile_form_rtl) . '"  id="arm_template_container_' . esc_attr($randomTempID) . '">';
                        if (!empty($current_user_info)) {
                            $_data = array($current_user_info);
                            $_data = $arm_members_directory->arm_prepare_users_detail_for_template($_data, $opts);
                            $_data = apply_filters('arm_change_user_detail_before_display_in_profile_and_directory', $_data, $opts);
                            $content .= $arm_members_directory->arm_profile_template_blocks((array) $temp_data, $_data, $opts);
                        }
                        $content .= '</div>';
                        $content .= '</div>';                    
                    } elseif ($type == 'directory') {

                        if($temp_data->arm_slug == 'directorytemplate6')
                        {
                            $arm_search_position = "top";
                            $arm_advanced_search_position = 'left';
                            $directoryno='directorytemplate6';
                        }
                        else
                        {
                            $arm_search_position = "top";
                            $directoryno=$temp_data->arm_slug;
                            $arm_advanced_search_position = 'top';
                        }
                        
                       
                        $content .= '<form method="POST" class="arm_directory_form_'.esc_attr($arm_search_position).' arm_directory_form_container ' . esc_attr($arm_directory_form_rtl) . '" data-temp="' . esc_attr($id) . '" onsubmit="return false;" action="#">';
                        $content .= '<div class="arm_template_loading" style="display: none;"><img src="' . MEMBERSHIPLITE_IMAGES_URL . '/loader_template.gif" alt="Loading.."></div>';
                        /* For Filter User List */
                        $sortbox = (isset($opts['template_options']['sortbox']) && $opts['template_options']['sortbox'] == '1') ? true : false;
                        $searchbox = (isset($opts['template_options']['searchbox']) && $opts['template_options']['searchbox'] == '1') ? true : false;

                        $default_order_class = ! empty( $opts['order'] ) && strtolower( $opts['order'] ) === 'desc' ? 'arm_sorting_order_desc' : 'arm_sorting_order_asc';

                        // For New Filters
                        //-------------------------------------------------------
                        $dbProfileFields = $arm_members_directory->arm_template_profile_fields();
                        $orderedFields = array();

                        if (!empty($opts['profile_fields'])) {
                           foreach($opts['profile_fields'] as $fieldK) {
                               if (isset($dbProfileFields[$fieldK])) {
                                    $orderedFields[$fieldK] = $dbProfileFields[$fieldK];
                                    unset($dbProfileFields[$fieldK]);
                               }
                           }
                        }

                        $arm_search_filter_title = !empty($common_messages['profile_template_search_filter_title']) ? $common_messages['profile_template_search_filter_title'] : esc_html__('Search Members', 'ARMember');

                        $tempOptions = !empty($temp_data->arm_options) ? $temp_data->arm_options : '';
                        
                        $armSearchType = !empty($tempOptions['search_type']) ? $tempOptions['search_type'] : '0';
                        $content .= '<div class="arm_search_filter_fields_wrapper arm_search_filter_fields_wrapper_'.$arm_search_position.' arm_search_filter_container_type_'.$armSearchType.'" id="arm_search_filter_fields_wrapper">';

                        if(!empty($armSearchType) && $searchbox && $directoryno != 'directorytemplate6' && $directoryno != 'directorytemplate7')
                        {
                            $content .= '<div class="arm_search_filter_title_div"><label class="arm_search_filter_title_label">'.$arm_search_filter_title.'</label></div>';
                            foreach($orderedFields as $armSearchkey => $armSearchValue)
                            {
                                $armSearchFieldType = isset($armSearchValue['type']) ? $armSearchValue['type'] : '';
                                $armSearchFieldId = isset($armSearchValue['id']) ? $armSearchValue['id'] : '';
                                $armSearchFieldLabel = isset($armSearchValue['label']) ? stripslashes_deep($armSearchValue['label']) : '';
                                $armSearchFieldId = 'arm_'.$armSearchFieldId.'_'.$randomTempID;

                                if($armSearchFieldType=='profile_cover')
                                {
                                    continue;
                                }
                                
                                $arm_search_field_item = '<div class="arm_search_filter_field_item_'.esc_attr($arm_advanced_search_position).'" armSearchFieldType='.esc_attr($armSearchFieldType).'>';
                                
                                $arm_search_field_item_label_start = '<div class="arm_dir_filter_label">';
                                $arm_search_field_item_label_end = '</div>';

                                $arm_search_field_item_input_start = '<div class="arm_dir_filter_input">';
                                $arm_search_field_item_input_end = '</div>';

                                if( $armSearchFieldType == "text" || $armSearchFieldType == "url" || $armSearchFieldType == "textarea")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label" for="'. esc_attr($armSearchFieldId).'">'. $armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;
                                    
                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<input type="text" name="arm_directory_field_list['.esc_attr($armSearchkey).']" aria-label="'.esc_attr($armSearchFieldLabel).'" id="'. esc_attr($armSearchFieldId).'">'.$arm_search_field_item_input_end;
                                }
                                else if($armSearchFieldType == "date")
                                {
                                    if( !wp_script_is('arm_bootstrap_datepicker_with_locale_js','enqueued')){
                                        wp_enqueue_script('arm_bootstrap_datepicker_with_locale_js');
                                    }
                                    $arm_search_field_item .= '<div class="arm_datetimepicker_field">';
                                    $armform = new ARM_Form();
                                    $userRegForm = $arm_member_forms->arm_get_single_member_forms('101');
                                    $arm_exists_form = $armform->arm_is_form_exists('101');
                                    if ($arm_exists_form) {
                                        $armform->init((object) $userRegForm);
                                    }
                                    $formSettings = $armform->settings;
                                    
                                    $dateFormatTypes = array(
                                        'm/d/Y' => 'MM/DD/YYYY',
                                        'd/m/Y' => 'DD/MM/YYYY',
                                        'Y/m/d' => 'YYYY/MM/DD',
                                        'M d, Y' => 'MMM DD, YYYY',
                                        'd M, Y' => 'DD MMM, YYYY',
                                        'Y, M d' => 'YYYY, MMM DD',
                                        'F d, Y' => 'MMMM DD, YYYY',
                                        'd F, Y' => 'DD MMMM, YYYY',
                                        'Y, F d' => 'YYYY, MMMM DD',
                                        'Y-m-d'  => 'YYYY-MM-DD'
                                    );
                                    $dateFormat = $dateFormatTypes[$formSettings['date_format']];
                                    $showTimePicker = '0';
                                    if (!empty($formSettings['show_time'])) {
                                        $showTimePicker = $formSettings['show_time'];
                                    }
                                    $calLocalization = '';
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label" for="'.esc_attr($armSearchFieldId).'">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;

                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<input type="text" name="arm_directory_field_list['.esc_attr($armSearchkey).']" class="arm_front_filter_datepicker arm_datepicker arm_datepicker_front" id="'.esc_attr($armSearchFieldId).'" data-dateformat="' . esc_attr($dateFormat) . '" data-date_field="arm_date_field_101" data-show_timepicker="' . esc_attr($showTimePicker) . '" data-cal_localization="' . esc_attr($calLocalization) . '" placeholder="'.esc_attr($armSearchFieldLabel).'">'.$arm_search_field_item_input_end;
                                    $arm_search_field_item .= '</div>';
                                }
                                else if($armSearchFieldType == "email")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;
                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<input type="email" name="arm_directory_field_list['.esc_attr($armSearchkey).']" placeholder="'. esc_attr($armSearchValue['placeholder']).'" id="'.esc_attr($armSearchFieldId).'">'.$arm_search_field_item_input_end;
                                }
                                else if($armSearchFieldType == "radio")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;
                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<div class="arm_search_filter_radio">';
                                    foreach($armSearchValue['options'] as $armSearchOptKey => $armSearchOptValue)
                                    {
                                        $armRadioLabelValue = $armSearchOptValue;
                                        $armRadioValue = $armSearchOptValue;
                                        if(strpos($armSearchOptValue, ':') !== false)
                                        {
                                            $armRadioValue = explode(':', $armSearchOptValue);
                                            $armRadioValue = end($armRadioValue);
                                            $armRadioLabelValue = substr($armSearchOptValue, 0, strrpos($armSearchOptValue, ':'));
                                        }
                                        $arm_search_field_item .= '<div class="arm_radio_field_div">';
                                        $arm_search_field_item .= '<input type="radio" name="arm_directory_field_list['.esc_attr($armSearchkey).']" placeholder="'. esc_attr($armSearchValue['placeholder']).'" id="'.esc_attr($armSearchFieldId).'_'.esc_attr($armSearchOptKey).'" value="'.esc_attr($armRadioValue).'">';

                                        $arm_search_field_item .= '<label class="arm_search_filter_field_radio_item_label" for="'.$armSearchFieldId.'_'.esc_attr($armSearchOptKey).'">'. wp_unslash( $armRadioLabelValue ) .'</label>';
                                        $arm_search_field_item .= '</div>';
                                    }
                                    $arm_search_field_item .= '</div>'.$arm_search_field_item_input_end;
                                }
                                else if($armSearchFieldType == "checkbox")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;
                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<div class="arm_search_filter_chk">';
                                    foreach($armSearchValue['options'] as $armSearchOptKey => $armSearchOptValue)
                                    {
                                        $armChkLabelValue = $armSearchOptValue;
                                        $armChkValue = $armSearchOptValue;
                                        if(strpos($armSearchOptValue, ':') !== false)
                                        {
                                            $armChkValue = explode(':', $armSearchOptValue);
                                            $armChkValue = end($armChkValue);
                                            $armChkLabelValue = substr($armSearchOptValue, 0, strrpos($armSearchOptValue, ':'));
                                        }
                                        
                                        $arm_search_field_item .= '<div class="arm_chk_field_div">';
                                        $arm_search_field_item .= '<input type="checkbox" name="arm_directory_field_list['.esc_attr($armSearchkey).'][]" id="'.esc_attr($armSearchFieldId).'_'.esc_attr($armSearchOptKey).'" value="'.esc_attr($armChkValue).'">';
                                        //$arm_search_field_item .= '<input type="hidden" name="arm_directory_field_list['.esc_attr($armSearchkey).'][]" id="'.esc_attr($armSearchFieldId).'_'.esc_attr($armSearchOptKey).'" value="'.esc_attr($armChkValue).'">';


                                        $arm_search_field_item .= '<label class="arm_search_filter_field_radio_item_label" for="'.esc_attr($armSearchFieldId).'_'.esc_attr($armSearchOptKey).'">'. wp_unslash( $armChkLabelValue ) .'</label>';
                                        $arm_search_field_item .= '</div>';
                                    }
                                    $arm_search_field_item .= '</div>'.$arm_search_field_item_input_end;
                                }
                                else if($armSearchFieldType == "select")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label" for="'.esc_attr($armSearchFieldId).'">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;
                                    $arm_search_field_item .= $arm_search_field_item_input_start;
                                
                                        $first_value = '';
                                        $first_label = '';
                                        $options_markup = '';
                                        
                                        foreach ($armSearchValue['options'] as $key => $opt) {
                                            $opt = strip_tags($opt);
                                            $label = $opt;
                                            $value = $opt;
                                        
                                            if (strpos($opt, ':') !== false) {
                                                $parts = explode(':', $opt);
                                                $value = end($parts);
                                                $label = substr($opt, 0, strrpos($opt, ':'));
                                            }
                                        
                                            if ($key === 0) {
                                                $first_value = $value;
                                                $first_label = $label;
                                            }
                                        
                                            $options_markup .= '<li class="arm_directory_filter_option" data-label="' . esc_attr( wp_unslash( $label ) ) . '" data-value="' . esc_attr( wp_unslash( $value ) ) . '">' . esc_html( wp_unslash( $label ) ) . '</li>';
                                        }
                                        
                                        if (empty($armCurrentValue) && $first_value !== '') {
                                            $armCurrentValue = $first_value;
                                            $armCurrentLabel = $first_label;
                                        }
                                        
                                        if (empty($armCurrentLabel)) {
                                            $armCurrentLabel = $first_label;
                                        }
                                        
                                        $arm_search_field_item .= '<input class="arm-selectpicker-input-control" style="display:contents; opacity:0" type="text" id="' . esc_attr($armSearchFieldId) . '" name="arm_directory_field_list[' . esc_attr($armSearchkey) . ']" value="' . esc_attr( wp_unslash( $armCurrentValue) ) . '" />';
                                        $arm_search_field_item .= '<dl class="arm_selectbox column_level_dd arm_member_form_dropdown arm_directory_filter_select arm-df__dropdown-control">';
                                        $arm_search_field_item .= '<dt tabindex="0"><span  class="arm_no_auto_complete">' . esc_html($armCurrentLabel) . '</span><i class="armfa armfa-caret-down armfa-lg"></i></dt>';
                                        $arm_search_field_item .= '<dd><ul data-id="' . esc_attr($armSearchFieldId) . '" style="display:none;">';
                                        $arm_search_field_item .= $options_markup;
                                        $arm_search_field_item .= '</ul></dd>';
                                        $arm_search_field_item .= '</dl>';

                                    
                                    $arm_search_field_item .= $arm_search_field_item_input_end;
                                }
                                $arm_search_field_item .= '</div>';

                                $content .= $arm_search_field_item;
                            }
                               
                        }
                        
                        if(!empty($armSearchType) && $searchbox)
                        {
                            if($directoryno == 'directorytemplate6' || $directoryno == 'directorytemplate7')
                            {
                                $arm_search_position = 'top';
                                $content .= '<div class="arm_search_filter_title_div"><label class="arm_search_filter_title_label">'.$arm_search_filter_title.'</label></div>';
                            }
                             
                            $arm_directory_search_placeholder = isset($common_messages['arm_directory_search_placeholder']) ? $common_messages['arm_directory_search_placeholder'] : esc_html__('Search','ARMember');
                            $content .= '<div class="arm_directory_filters_wrapper arm_directory_filters_wrapper_'.esc_attr($arm_search_position).'">';
                            $armFilterSortByTxt = !empty($common_messages['directory_sort_by_field']) ? $common_messages['directory_sort_by_field'] : esc_html__('Sort By', 'ARMember');
                            $content .= '<input type="hidden" name="listof" value="all">';
                           
                            if ($searchbox) {

                                $arm_directory_filter_btn_content = "";
                                if(!empty($armSearchType)){
                                    $arm_directory_search_button = isset($common_messages['arm_directory_search_button']) ? $common_messages['arm_directory_search_button'] : esc_html__('Search','ARMember');
                                    $arm_directory_reset_button = isset($common_messages['arm_directory_reset_button']) ? $common_messages['arm_directory_reset_button'] : esc_html__('Reset','ARMember');
                                    $arm_directory_filter_btn_content .= '<div class="arm_button_search_filter_btn_div arm_button_search_filter_btn_div_'.$arm_search_position.'">';

                                    $arm_directory_filter_btn_content .= '
                                        <button type="button" class="arm_directory_search_btn arm_search_btn_container" onclick="arm_handle_directory_temp_search_button(this)">
                                            <i class="armfa armfa-search"></i>
                                            <span>' . $arm_directory_search_button . '</span>
                                            <svg class="arm_dir_temp_search_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                                <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                                    <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                                </path>
                                            </svg>
                                        </button>';
                                    if ($directoryno != 'directorytemplate7') {
                                        $arm_directory_filter_btn_content .= '
                                        <button type="button" class="arm_directory_clear_btn arm_directory_search_btn arm_search_btn_container" tabindex="0" style="" onclick="arm_handle_directory_temp_clear_button(this)">
                                            <i class="arm_dir_reset_icon">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true">
                                                    <path fill="currentColor" d="M320 128C263.2 128 212.1 152.7 176.9 192L224 192C241.7 192 256 206.3 256 224C256 241.7 241.7 256 224 256L96 256C78.3 256 64 241.7 64 224L64 96C64 78.3 78.3 64 96 64C113.7 64 128 78.3 128 96L128 150.7C174.9 97.6 243.5 64 320 64C461.4 64 576 178.6 576 320C576 461.4 461.4 576 320 576C233 576 156.1 532.6 109.9 466.3C99.8 451.8 103.3 431.9 117.8 421.7C132.3 411.5 152.2 415.1 162.4 429.6C197.2 479.4 254.8 511.9 320 511.9C426 511.9 512 425.9 512 319.9C512 213.9 426 128 320 128Z"/>
                                                /svg>
                                            </i>
                                            <span>' . $arm_directory_reset_button . '</span>
                                            <svg class="arm_dir_temp_clear_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                                <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                                    <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                                </path>
                                            </svg>
                                        </button>';
                                    }

                                    $arm_directory_filter_btn_content .= '</div>';
                                }

                                $content .= '<div class="arm_directory_search_wrapper">';
                                
                                $arm_directory_filter_list = '';

                                $content .= '
                                    <div class="arm_search_input_wrapper">
                                        <svg class="arm_search_group_icon" width="18" height="18" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <path d="M9.16667 15.8333C12.8486 15.8333 15.8333 12.8486 15.8333 9.16667C15.8333 5.48477 12.8486 2.5 9.16667 2.5C5.48477 2.5 2.5 5.48477 2.5 9.16667C2.5 12.8486 5.48477 15.8333 9.16667 15.8333Z" stroke="#99A1AF" stroke-width="1.66667" stroke-linecap="round" stroke-linejoin="round"/>
                                            <path d="M17.5013 17.4998L13.918 13.9165" stroke="#99A1AF" stroke-width="1.66667" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        <input type="text" name="search" value="' . esc_attr($search) . '" class="arm_directory_search_box" id="arm_template_directory_search_box" placeholder="' . esc_attr($arm_directory_search_placeholder) . '">
                                    </div>';
                                
                                if ($sortbox) {
                                    $arm_directory_option = array();
                                    $arm_directory_option = $this->arm_directory_listby_select_func( $arm_directory_option, $opts, $alphabaticalSortByTxt, $recentlyJoinedTxt, $armFilterSortByTxt );
                                    $arm_directory_option = apply_filters('arm_directory_listby_select_external',$arm_directory_option);
                                    $content .= '<div class="arm_directory_list_by_filters">';

                                        $current_value = ! empty( $arm_directory_option ) ? reset( $arm_directory_option ) : '';
                                        $current_label = '';
                                        $arm_directory_filter_list = '';
                                    
                                        if (!empty($arm_directory_option)) {
                                            if (isset($arm_directory_option[$current_value])) {
                                                $current_label = $arm_directory_option[$current_value];
                                            } else {
                                                reset($arm_directory_option);
                                                $current_value = key($arm_directory_option);
                                                $current_label = current($arm_directory_option);
                                            }
                                        }

                                        $opts['orderby'] = ! empty( $current_value ) ? sanitize_text_field( $current_value ) : 'display_name';
                                    
                                        if (!empty($arm_directory_option)) {
                                            foreach ($arm_directory_option as $arm_key => $arm_label) {
                                                $arm_label = strip_tags($arm_label);
                                                $arm_directory_filter_list .= '<li class="arm_directory_filter_option" data-label="' . esc_attr($arm_label) . '" data-value="' . esc_attr($arm_key) . '">' . esc_html($arm_label) . '</li>';
                                            }
                                        }
                                    
                                        $content .= '<input class="arm-selectpicker-input-control arm_directory_listby_select" style="display:contents; opacity:0" type="text" id="orderby_input_'.esc_attr($randomTempID).'" name="orderby" value="' . esc_attr($current_value) . '" />';
                                        $content .= '<dl class="arm_selectbox column_level_dd arm_member_form_dropdown arm_directory_filter_select arm-df__dropdown-control">';
                                        $content .= '<dt tabindex="0"><span  class="arm_no_auto_complete">' . esc_html($current_label) . '</span><i class="armfa armfa-caret-down armfa-lg"></i></dt>';
                                        $content .= '<dd><ul data-id="orderby_input_'.esc_attr($randomTempID).'" style="display:none;">';
                                        $content .= $arm_directory_filter_list;
                                        $content .= '</ul></dd>';
                                        $content .= '</dl>';
                                
                                    $content .= '</div>';

                                    $content .= '<button type="button" class="arm_temp_sorting_order_button arm_search_btn_container ' . esc_attr( $default_order_class ) . '" tabindex="0" aria-label="' . esc_attr__( 'Sort order', 'ARMember' ) . '" onclick="arm_handle_directory_temp_sorting_order_button(this)">
                                        <svg class="arm_sorting_order_img arm_sorting_order_asc" width="20" height="20" viewBox="0 0 20 20" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                        <path d="M2.77505 3.4C2.95083 3.22444 3.18911 3.12582 3.43755 3.12582C3.68599 3.12582 3.92427 3.22444 4.10005 3.4L6.60005 5.9C6.76565 6.07772 6.85581 6.31278 6.85152 6.55565C6.84724 6.79853 6.74885 7.03026 6.57708 7.20203C6.40531 7.37379 6.17358 7.47218 5.93071 7.47647C5.68783 7.48075 5.45277 7.3906 5.27505 7.225L4.37505 6.325V15.9375C4.37505 16.1861 4.27628 16.4246 4.10046 16.6004C3.92465 16.7762 3.68619 16.875 3.43755 16.875C3.18891 16.875 2.95045 16.7762 2.77464 16.6004C2.59882 16.4246 2.50005 16.1861 2.50005 15.9375V6.325L1.60005 7.225C1.42233 7.3906 1.18728 7.48075 0.944399 7.47647C0.701523 7.47218 0.469791 7.37379 0.298025 7.20203C0.126259 7.03026 0.0278688 6.79853 0.0235836 6.55565C0.0192983 6.31278 0.109452 6.07772 0.275052 5.9L2.77505 3.4ZM9.68755 15C9.43891 15 9.20045 15.0988 9.02464 15.2746C8.84882 15.4504 8.75005 15.6889 8.75005 15.9375C8.75005 16.1861 8.84882 16.4246 9.02464 16.6004C9.20045 16.7762 9.43891 16.875 9.68755 16.875H19.0626C19.3112 16.875 19.5496 16.7762 19.7255 16.6004C19.9013 16.4246 20.0001 16.1861 20.0001 15.9375C20.0001 15.6889 19.9013 15.4504 19.7255 15.2746C19.5496 15.0988 19.3112 15 19.0626 15H9.68755ZM9.68755 10.9375C9.43891 10.9375 9.20045 10.8387 9.02464 10.6629C8.84882 10.4871 8.75005 10.2486 8.75005 10C8.75005 9.75136 8.84882 9.5129 9.02464 9.33709C9.20045 9.16127 9.43891 9.0625 9.68755 9.0625H16.5626C16.8112 9.0625 17.0496 9.16127 17.2255 9.33709C17.4013 9.5129 17.5001 9.75136 17.5001 10C17.5001 10.2486 17.4013 10.4871 17.2255 10.6629C17.0496 10.8387 16.8112 10.9375 16.5626 10.9375H9.68755ZM9.68755 5C9.43891 5 9.20045 4.90123 9.02464 4.72541C8.84882 4.5496 8.75005 4.31114 8.75005 4.0625C8.75005 3.81386 8.84882 3.5754 9.02464 3.39959C9.20045 3.22377 9.43891 3.125 9.68755 3.125H12.8126C13.0612 3.125 13.2996 3.22377 13.4755 3.39959C13.6513 3.5754 13.7501 3.81386 13.7501 4.0625C13.7501 4.31114 13.6513 4.5496 13.4755 4.72541C13.2996 4.90123 13.0612 5 12.8126 5H9.68755Z" fill-rule="evenodd" clip-rule="evenodd" fill="currentColor"/>
                                        </svg>

                                        <svg class="arm_sorting_order_img arm_sorting_order_desc" width="20" height="20" viewBox="0 0 20 20" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                        <path d="M2.77495 16.6C2.95073 16.7756 3.18901 16.8742 3.43745 16.8742C3.68589 16.8742 3.92417 16.7756 4.09995 16.6L6.59995 14.1C6.69206 14.0142 6.76593 13.9107 6.81717 13.7957C6.86841 13.6807 6.89597 13.5565 6.89819 13.4307C6.90041 13.3048 6.87725 13.1797 6.8301 13.063C6.78295 12.9463 6.71277 12.8402 6.62375 12.7512C6.53472 12.6622 6.42868 12.592 6.31194 12.5448C6.19521 12.4977 6.07017 12.4745 5.94429 12.4768C5.81842 12.479 5.69427 12.5065 5.57928 12.5578C5.46428 12.609 5.36077 12.6829 5.27495 12.775L4.37495 13.675V4.0625C4.37495 3.81386 4.27618 3.5754 4.10036 3.39959C3.92455 3.22377 3.68609 3.125 3.43745 3.125C3.18881 3.125 2.95035 3.22377 2.77454 3.39959C2.59872 3.5754 2.49995 3.81386 2.49995 4.0625V13.675L1.59995 12.775C1.51412 12.6829 1.41062 12.609 1.29562 12.5578C1.18062 12.5065 1.05648 12.479 0.930601 12.4768C0.804722 12.4745 0.679686 12.4977 0.562951 12.5448C0.446216 12.592 0.340173 12.6622 0.25115 12.7512C0.162126 12.8402 0.0919458 12.9463 0.0447945 13.063C-0.00235675 13.1797 -0.0255126 13.3048 -0.0232916 13.4307C-0.0210706 13.5565 0.00648167 13.6807 0.0577216 13.7957C0.108962 13.9107 0.182839 14.0142 0.274948 14.1L2.77495 16.6ZM8.74995 4.0625C8.74995 3.81386 8.84872 3.5754 9.02454 3.39959C9.20035 3.22377 9.43881 3.125 9.68745 3.125H19.0624C19.3111 3.125 19.5495 3.22377 19.7254 3.39959C19.9012 3.5754 19.9999 3.81386 19.9999 4.0625C19.9999 4.31114 19.9012 4.5496 19.7254 4.72541C19.5495 4.90123 19.3111 5 19.0624 5H9.68745C9.43881 5 9.20035 4.90123 9.02454 4.72541C8.84872 4.5496 8.74995 4.31114 8.74995 4.0625ZM9.68745 9.0625C9.43881 9.0625 9.20035 9.16127 9.02454 9.33709C8.84872 9.5129 8.74995 9.75136 8.74995 10C8.74995 10.2486 8.84872 10.4871 9.02454 10.6629C9.20035 10.8387 9.43881 10.9375 9.68745 10.9375H16.5624C16.8111 10.9375 17.0495 10.8387 17.2254 10.6629C17.4012 10.4871 17.4999 10.2486 17.4999 10C17.4999 9.75136 17.4012 9.5129 17.2254 9.33709C17.0495 9.16127 16.8111 9.0625 16.5624 9.0625H9.68745ZM9.68745 15C9.43881 15 9.20035 15.0988 9.02454 15.2746C8.84872 15.4504 8.74995 15.6889 8.74995 15.9375C8.74995 16.1861 8.84872 16.4246 9.02454 16.6004C9.20035 16.7762 9.43881 16.875 9.68745 16.875H12.8124C13.0611 16.875 13.2995 16.7762 13.4754 16.6004C13.6512 16.4246 13.7499 16.1861 13.7499 15.9375C13.7499 15.6889 13.6512 15.4504 13.4754 15.2746C13.2995 15.0988 13.0611 15 12.8124 15H9.68745Z" fill-rule="evenodd" clip-rule="evenodd" fill="currentColor"/>
                                        </svg>
                                        <svg class="arm_dir_temp_sorting_order_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                            <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                                <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                            </path>
                                        </svg>
                                    </button>';

                                }
                                    else {
                                        // $content .= '<input type="hidden" name="orderby" value="login">';
                                        $default_order_by = 'login';
                                        $default_order_by = apply_filters('arm_directory_default_order_by', $default_order_by);
                                        $content .= '<input type="hidden" name="orderby" value="'.esc_attr( $default_order_by ).'">';
                                        $opts['orderby'] = $default_order_by;
                                    }
                                $content .= $arm_directory_filter_btn_content;

                                    if($sortbox){
                                        $content .= '<div class="arm_advance_sorting_filter_container">';
                                        $content .= '<div class="arm_advance_sorting_filter_button_container" style="display: none;">';
                                        $content .= '<button type="button" class="arm_advance_sorting_filter_button">';
                                        $content .= '<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M2.5 13.3334L5.83333 16.6667L9.16667 13.3334" stroke="#99A1AF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                        <path d="M5.83398 16.6667V3.33337" stroke="#99A1AF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                        <path d="M17.5007 6.66671L14.1673 3.33337L10.834 6.66671" stroke="#99A1AF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                        <path d="M14.166 3.33337V16.6667" stroke="#99A1AF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                        ';
                                        $content .= '</button>';
                                        $content .= '</div>';
                                        $content .= '<div class="arm_advance_sorting_filters_container" style="display: none;">';
                                        $content .= '<dd>';
                                        $content .= '<ul class="arm_directory_filter_select_list">';
                                        $content .= $arm_directory_filter_list;
                                        $content .= '</ul>';
                                        $content .= '</dd>';
                                        $content .= '</div>';
                                        $content .= '</div>';

                                        $content .= '<button type="button" class="arm_advance_sorting_order_button arm_temp_sorting_order_button arm_search_btn_container ' . esc_attr( $default_order_class ) . '" tabindex="0" aria-label="' . esc_attr__( 'Sort order', 'ARMember' ) . '" onclick="arm_handle_directory_temp_sorting_order_button(this)" style="display: none;">
                                            <svg class="arm_sorting_order_img arm_sorting_order_asc" width="20" height="20" viewBox="0 0 20 20" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                            <path d="M2.77505 3.4C2.95083 3.22444 3.18911 3.12582 3.43755 3.12582C3.68599 3.12582 3.92427 3.22444 4.10005 3.4L6.60005 5.9C6.76565 6.07772 6.85581 6.31278 6.85152 6.55565C6.84724 6.79853 6.74885 7.03026 6.57708 7.20203C6.40531 7.37379 6.17358 7.47218 5.93071 7.47647C5.68783 7.48075 5.45277 7.3906 5.27505 7.225L4.37505 6.325V15.9375C4.37505 16.1861 4.27628 16.4246 4.10046 16.6004C3.92465 16.7762 3.68619 16.875 3.43755 16.875C3.18891 16.875 2.95045 16.7762 2.77464 16.6004C2.59882 16.4246 2.50005 16.1861 2.50005 15.9375V6.325L1.60005 7.225C1.42233 7.3906 1.18728 7.48075 0.944399 7.47647C0.701523 7.47218 0.469791 7.37379 0.298025 7.20203C0.126259 7.03026 0.0278688 6.79853 0.0235836 6.55565C0.0192983 6.31278 0.109452 6.07772 0.275052 5.9L2.77505 3.4ZM9.68755 15C9.43891 15 9.20045 15.0988 9.02464 15.2746C8.84882 15.4504 8.75005 15.6889 8.75005 15.9375C8.75005 16.1861 8.84882 16.4246 9.02464 16.6004C9.20045 16.7762 9.43891 16.875 9.68755 16.875H19.0626C19.3112 16.875 19.5496 16.7762 19.7255 16.6004C19.9013 16.4246 20.0001 16.1861 20.0001 15.9375C20.0001 15.6889 19.9013 15.4504 19.7255 15.2746C19.5496 15.0988 19.3112 15 19.0626 15H9.68755ZM9.68755 10.9375C9.43891 10.9375 9.20045 10.8387 9.02464 10.6629C8.84882 10.4871 8.75005 10.2486 8.75005 10C8.75005 9.75136 8.84882 9.5129 9.02464 9.33709C9.20045 9.16127 9.43891 9.0625 9.68755 9.0625H16.5626C16.8112 9.0625 17.0496 9.16127 17.2255 9.33709C17.4013 9.5129 17.5001 9.75136 17.5001 10C17.5001 10.2486 17.4013 10.4871 17.2255 10.6629C17.0496 10.8387 16.8112 10.9375 16.5626 10.9375H9.68755ZM9.68755 5C9.43891 5 9.20045 4.90123 9.02464 4.72541C8.84882 4.5496 8.75005 4.31114 8.75005 4.0625C8.75005 3.81386 8.84882 3.5754 9.02464 3.39959C9.20045 3.22377 9.43891 3.125 9.68755 3.125H12.8126C13.0612 3.125 13.2996 3.22377 13.4755 3.39959C13.6513 3.5754 13.7501 3.81386 13.7501 4.0625C13.7501 4.31114 13.6513 4.5496 13.4755 4.72541C13.2996 4.90123 13.0612 5 12.8126 5H9.68755Z" fill-rule="evenodd" clip-rule="evenodd" fill="currentColor"/>
                                            </svg>
        
                                            <svg class="arm_sorting_order_img arm_sorting_order_desc" width="20" height="20" viewBox="0 0 20 20" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                            <path d="M2.77495 16.6C2.95073 16.7756 3.18901 16.8742 3.43745 16.8742C3.68589 16.8742 3.92417 16.7756 4.09995 16.6L6.59995 14.1C6.69206 14.0142 6.76593 13.9107 6.81717 13.7957C6.86841 13.6807 6.89597 13.5565 6.89819 13.4307C6.90041 13.3048 6.87725 13.1797 6.8301 13.063C6.78295 12.9463 6.71277 12.8402 6.62375 12.7512C6.53472 12.6622 6.42868 12.592 6.31194 12.5448C6.19521 12.4977 6.07017 12.4745 5.94429 12.4768C5.81842 12.479 5.69427 12.5065 5.57928 12.5578C5.46428 12.609 5.36077 12.6829 5.27495 12.775L4.37495 13.675V4.0625C4.37495 3.81386 4.27618 3.5754 4.10036 3.39959C3.92455 3.22377 3.68609 3.125 3.43745 3.125C3.18881 3.125 2.95035 3.22377 2.77454 3.39959C2.59872 3.5754 2.49995 3.81386 2.49995 4.0625V13.675L1.59995 12.775C1.51412 12.6829 1.41062 12.609 1.29562 12.5578C1.18062 12.5065 1.05648 12.479 0.930601 12.4768C0.804722 12.4745 0.679686 12.4977 0.562951 12.5448C0.446216 12.592 0.340173 12.6622 0.25115 12.7512C0.162126 12.8402 0.0919458 12.9463 0.0447945 13.063C-0.00235675 13.1797 -0.0255126 13.3048 -0.0232916 13.4307C-0.0210706 13.5565 0.00648167 13.6807 0.0577216 13.7957C0.108962 13.9107 0.182839 14.0142 0.274948 14.1L2.77495 16.6ZM8.74995 4.0625C8.74995 3.81386 8.84872 3.5754 9.02454 3.39959C9.20035 3.22377 9.43881 3.125 9.68745 3.125H19.0624C19.3111 3.125 19.5495 3.22377 19.7254 3.39959C19.9012 3.5754 19.9999 3.81386 19.9999 4.0625C19.9999 4.31114 19.9012 4.5496 19.7254 4.72541C19.5495 4.90123 19.3111 5 19.0624 5H9.68745C9.43881 5 9.20035 4.90123 9.02454 4.72541C8.84872 4.5496 8.74995 4.31114 8.74995 4.0625ZM9.68745 9.0625C9.43881 9.0625 9.20035 9.16127 9.02454 9.33709C8.84872 9.5129 8.74995 9.75136 8.74995 10C8.74995 10.2486 8.84872 10.4871 9.02454 10.6629C9.20035 10.8387 9.43881 10.9375 9.68745 10.9375H16.5624C16.8111 10.9375 17.0495 10.8387 17.2254 10.6629C17.4012 10.4871 17.4999 10.2486 17.4999 10C17.4999 9.75136 17.4012 9.5129 17.2254 9.33709C17.0495 9.16127 16.8111 9.0625 16.5624 9.0625H9.68745ZM9.68745 15C9.43881 15 9.20035 15.0988 9.02454 15.2746C8.84872 15.4504 8.74995 15.6889 8.74995 15.9375C8.74995 16.1861 8.84872 16.4246 9.02454 16.6004C9.20035 16.7762 9.43881 16.875 9.68745 16.875H12.8124C13.0611 16.875 13.2995 16.7762 13.4754 16.6004C13.6512 16.4246 13.7499 16.1861 13.7499 15.9375C13.7499 15.6889 13.6512 15.4504 13.4754 15.2746C13.2995 15.0988 13.0611 15 12.8124 15H9.68745Z" fill-rule="evenodd" clip-rule="evenodd" fill="currentColor"/>
                                            </svg>
                                            <svg class="arm_dir_temp_sorting_order_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                                <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                                    <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                                </path>
                                            </svg>
                                        </button>';
                                    }
                                    $content .= '<div class="arm_advance_search_filter_button_container" style="display: none;">';
                                    $content .= '<button type="button" class="arm_advance_search_filter_button">';
                                    $content .= '<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M1.66602 4.16669H18.3327" stroke="#99A1AF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M5 10H15" stroke="#99A1AF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M7.5 15.8333H12.5" stroke="#99A1AF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    ';
                                    $content .= '</button>';
                                    $content .= '</div>';

                                
                                $content .= '</div>';
                                
                            } else {
                                $content .= '<input type="hidden" name="search" value="">';
                            }

                            $content .= '<div class="armclear"></div>';
                            $content .= '</div>';
                            $content .= '<div class="armclear"></div>';
                        }
                        else
                        {
                            $arm_directory_search_placeholder = isset($common_messages['arm_directory_search_placeholder']) ? $common_messages['arm_directory_search_placeholder'] : esc_html__('Search','ARMember');
                            $armFilterSortByTxt = !empty($common_messages['directory_sort_by_field']) ? $common_messages['directory_sort_by_field'] : esc_html__('Sort By', 'ARMember');
                            if(empty($searchbox) && empty($sortbox) ) {
                                $content .= '<div class="arm_directory_filters_wrapper arm_empty_directory_filter_wrapper">';
                            }else{
                                $content .= '<div class="arm_directory_filters_wrapper">';
                            }
                            
                            if ($searchbox) {
                                $content .= '<div class="arm_directory_field_list_filter">';

                                    $current_field_label = $opts['search_all_text_label'];
                                    $field_options_markup = '<li class="arm_directory_filter_option" data-label="' . esc_attr($opts['search_all_text_label']) . '" data-value="all">' . esc_html($opts['search_all_text_label']) . '</li>';
                                    
                                    if ($arm_directory_field_list !== 'all') {
                                        $armFormFields = $arm_members_directory->arm_template_profile_fields();
                                        if (isset($armFormFields[$arm_directory_field_list])) {
                                            $current_field_label = $armFormFields[$arm_directory_field_list]['label'];
                                        }
                                    }
                                
                                    if (!empty($opts['profile_fields']) && is_array($opts['profile_fields'])) {
                                        $armFormFields = $arm_members_directory->arm_template_profile_fields();
                                        foreach ($opts['profile_fields'] as $arm_profile_fields_key) {
                                            if (isset($armFormFields[$arm_profile_fields_key])) {
                                                $arm_profile_fields_key = strip_tags($arm_profile_fields_key);
                                                $clean_label = strip_tags($armFormFields[$arm_profile_fields_key]['label']);
                                                $field_options_markup .= '<li class="arm_directory_filter_option" data-label="' . esc_attr($clean_label) . '" data-value="' . esc_attr($arm_profile_fields_key) . '">' . esc_html($clean_label) . '</li>';
                                            }
                                        }
                                    }
                                
                                    $content .= '<input class="arm-selectpicker-input-control" style="display:contents; opacity:0" type="text" id="arm_directory_field_list_input" name="arm_directory_field_list" value="' . esc_attr($arm_directory_field_list) . '" />';
                                    $content .= '<dl class="arm_selectbox column_level_dd arm_member_form_dropdown arm_directory_filter_select arm-df__dropdown-control">';
                                    $content .= '<dt tabindex="0"><span  class="arm_no_auto_complete">' . esc_html($current_field_label) . '</span><i class="armfa armfa-caret-down armfa-lg"></i></dt>';
                                    $content .= '<dd><ul data-id="arm_directory_field_list_input" style="display:none;">';
                                    $content .= $field_options_markup;
                                    $content .= '</ul></dd>';
                                    $content .= '</dl>';

                                

                                $content .= '</div>';
                                $content .= '<div class="arm_directory_search_wrapper arm_search_btn_container">';
                                $content .= '<input type="text" name="search" value="' . esc_attr($search) . '" class="arm_directory_search_box" placeholder="' . esc_attr($arm_directory_search_placeholder) . '">';
                                $content .= '
                                <a type="button" class="arm_directory_search_btn arm_search_btn_container" tabindex="0" style="width:40px;" onclick="arm_handle_directory_temp_search_button(this)">
                                    <i class="armfa armfa-search"></i>
                                    <svg class="arm_dir_temp_search_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                        <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                            <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                        </path>
                                    </svg>
                                </a>';
                                $content .= '<div class="arm_directory_clear_wrapper ">';
                                $content .= '
                                <a type="button" class="arm_directory_clear_btn arm_directory_search_btn arm_search_btn_container" tabindex="0" style="" onclick="arm_handle_directory_temp_clear_button(this)">
                                    <i class="arm_dir_reset_icon">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true">
                                            <path fill="currentColor" d="M320 128C263.2 128 212.1 152.7 176.9 192L224 192C241.7 192 256 206.3 256 224C256 241.7 241.7 256 224 256L96 256C78.3 256 64 241.7 64 224L64 96C64 78.3 78.3 64 96 64C113.7 64 128 78.3 128 96L128 150.7C174.9 97.6 243.5 64 320 64C461.4 64 576 178.6 576 320C576 461.4 461.4 576 320 576C233 576 156.1 532.6 109.9 466.3C99.8 451.8 103.3 431.9 117.8 421.7C132.3 411.5 152.2 415.1 162.4 429.6C197.2 479.4 254.8 511.9 320 511.9C426 511.9 512 425.9 512 319.9C512 213.9 426 128 320 128Z"/>
                                        /svg>
                                    </i>
                                    <svg class="arm_dir_temp_clear_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                        <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                            <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                        </path>
                                    </svg>
                                </a>';
                                $content .= '</div>';
                                $content .= '</div>';

                                
                            } else {
                                $content .= '<input type="hidden" name="search" value="">';
                            }
                            $content .= '<input type="hidden" name="listof" value="all">';
                        
                            if ($sortbox) {
                                $arm_directory_option = array();
                                $arm_directory_option = $this->arm_directory_listby_select_func( $arm_directory_option, $opts, $alphabaticalSortByTxt, $recentlyJoinedTxt, $armFilterSortByTxt );
                                $arm_directory_option = apply_filters('arm_directory_listby_select_external', $arm_directory_option);
                                
                                $content .= '<div class="arm_directory_list_by_filters">';
                                
                                    if ( ! empty( $arm_directory_option ) ) {
                                        reset( $arm_directory_option );
                                        $orderby = key( $arm_directory_option );
                                    }

                                    $opts['orderby'] = ! empty( $orderby ) ? sanitize_text_field( $orderby ) : 'display_name';

                                    $current_sort_label = !empty($arm_directory_option[$orderby]) ? $arm_directory_option[$orderby] : reset($arm_directory_option);
                                    $sort_options_markup = '';
                                    
                                    if (!empty($arm_directory_option)) {
                                        foreach ($arm_directory_option as $arm_key => $arm_label) {
                                            $arm_label = strip_tags($arm_label);
                                            $sort_options_markup .= '<li class="arm_directory_filter_option" data-label="' . esc_attr($arm_label) . '" data-value="' . esc_attr($arm_key) . '">' . esc_html($arm_label) . '</li>';
                                        }
                                    }
                                
                                    $content .= '<input class="arm-selectpicker-input-control arm_directory_listby_select" style="display:contents; opacity:0" type="text" id="orderby_input_'.esc_attr($randomTempID).'" name="orderby" value="' . esc_attr($orderby) . '" />';
                                    $content .= '<dl class="arm_selectbox column_level_dd arm_member_form_dropdown arm_directory_filter_select arm-df__dropdown-control">';
                                    $content .= '<dt tabindex="0"><span  class="arm_no_auto_complete">' . esc_html($current_sort_label) . '</span><i class="armfa armfa-caret-down armfa-lg"></i></dt>';
                                    $content .= '<dd><ul data-id="orderby_input_'.esc_attr($randomTempID).'" style="display:none;">';
                                    $content .= $sort_options_markup;
                                    $content .= '</ul></dd>';
                                    $content .= '</dl>';

                                $content .= '</div>';

                                $content .= '<button type="button" class="arm_temp_sorting_order_button arm_search_btn_container ' . esc_attr( $default_order_class ) . '" tabindex="0" aria-label="' . esc_attr__( 'Sort order', 'ARMember' ) . '" onclick="arm_handle_directory_temp_sorting_order_button(this)" >
                                    <svg class="arm_sorting_order_img arm_sorting_order_asc" width="20" height="20" viewBox="0 0 20 20" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                    <path d="M2.77505 3.4C2.95083 3.22444 3.18911 3.12582 3.43755 3.12582C3.68599 3.12582 3.92427 3.22444 4.10005 3.4L6.60005 5.9C6.76565 6.07772 6.85581 6.31278 6.85152 6.55565C6.84724 6.79853 6.74885 7.03026 6.57708 7.20203C6.40531 7.37379 6.17358 7.47218 5.93071 7.47647C5.68783 7.48075 5.45277 7.3906 5.27505 7.225L4.37505 6.325V15.9375C4.37505 16.1861 4.27628 16.4246 4.10046 16.6004C3.92465 16.7762 3.68619 16.875 3.43755 16.875C3.18891 16.875 2.95045 16.7762 2.77464 16.6004C2.59882 16.4246 2.50005 16.1861 2.50005 15.9375V6.325L1.60005 7.225C1.42233 7.3906 1.18728 7.48075 0.944399 7.47647C0.701523 7.47218 0.469791 7.37379 0.298025 7.20203C0.126259 7.03026 0.0278688 6.79853 0.0235836 6.55565C0.0192983 6.31278 0.109452 6.07772 0.275052 5.9L2.77505 3.4ZM9.68755 15C9.43891 15 9.20045 15.0988 9.02464 15.2746C8.84882 15.4504 8.75005 15.6889 8.75005 15.9375C8.75005 16.1861 8.84882 16.4246 9.02464 16.6004C9.20045 16.7762 9.43891 16.875 9.68755 16.875H19.0626C19.3112 16.875 19.5496 16.7762 19.7255 16.6004C19.9013 16.4246 20.0001 16.1861 20.0001 15.9375C20.0001 15.6889 19.9013 15.4504 19.7255 15.2746C19.5496 15.0988 19.3112 15 19.0626 15H9.68755ZM9.68755 10.9375C9.43891 10.9375 9.20045 10.8387 9.02464 10.6629C8.84882 10.4871 8.75005 10.2486 8.75005 10C8.75005 9.75136 8.84882 9.5129 9.02464 9.33709C9.20045 9.16127 9.43891 9.0625 9.68755 9.0625H16.5626C16.8112 9.0625 17.0496 9.16127 17.2255 9.33709C17.4013 9.5129 17.5001 9.75136 17.5001 10C17.5001 10.2486 17.4013 10.4871 17.2255 10.6629C17.0496 10.8387 16.8112 10.9375 16.5626 10.9375H9.68755ZM9.68755 5C9.43891 5 9.20045 4.90123 9.02464 4.72541C8.84882 4.5496 8.75005 4.31114 8.75005 4.0625C8.75005 3.81386 8.84882 3.5754 9.02464 3.39959C9.20045 3.22377 9.43891 3.125 9.68755 3.125H12.8126C13.0612 3.125 13.2996 3.22377 13.4755 3.39959C13.6513 3.5754 13.7501 3.81386 13.7501 4.0625C13.7501 4.31114 13.6513 4.5496 13.4755 4.72541C13.2996 4.90123 13.0612 5 12.8126 5H9.68755Z" fill-rule="evenodd" clip-rule="evenodd" fill="currentColor"/>
                                    </svg>

                                    <svg class="arm_sorting_order_img arm_sorting_order_desc" width="20" height="20" viewBox="0 0 20 20" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                    <path d="M2.77495 16.6C2.95073 16.7756 3.18901 16.8742 3.43745 16.8742C3.68589 16.8742 3.92417 16.7756 4.09995 16.6L6.59995 14.1C6.69206 14.0142 6.76593 13.9107 6.81717 13.7957C6.86841 13.6807 6.89597 13.5565 6.89819 13.4307C6.90041 13.3048 6.87725 13.1797 6.8301 13.063C6.78295 12.9463 6.71277 12.8402 6.62375 12.7512C6.53472 12.6622 6.42868 12.592 6.31194 12.5448C6.19521 12.4977 6.07017 12.4745 5.94429 12.4768C5.81842 12.479 5.69427 12.5065 5.57928 12.5578C5.46428 12.609 5.36077 12.6829 5.27495 12.775L4.37495 13.675V4.0625C4.37495 3.81386 4.27618 3.5754 4.10036 3.39959C3.92455 3.22377 3.68609 3.125 3.43745 3.125C3.18881 3.125 2.95035 3.22377 2.77454 3.39959C2.59872 3.5754 2.49995 3.81386 2.49995 4.0625V13.675L1.59995 12.775C1.51412 12.6829 1.41062 12.609 1.29562 12.5578C1.18062 12.5065 1.05648 12.479 0.930601 12.4768C0.804722 12.4745 0.679686 12.4977 0.562951 12.5448C0.446216 12.592 0.340173 12.6622 0.25115 12.7512C0.162126 12.8402 0.0919458 12.9463 0.0447945 13.063C-0.00235675 13.1797 -0.0255126 13.3048 -0.0232916 13.4307C-0.0210706 13.5565 0.00648167 13.6807 0.0577216 13.7957C0.108962 13.9107 0.182839 14.0142 0.274948 14.1L2.77495 16.6ZM8.74995 4.0625C8.74995 3.81386 8.84872 3.5754 9.02454 3.39959C9.20035 3.22377 9.43881 3.125 9.68745 3.125H19.0624C19.3111 3.125 19.5495 3.22377 19.7254 3.39959C19.9012 3.5754 19.9999 3.81386 19.9999 4.0625C19.9999 4.31114 19.9012 4.5496 19.7254 4.72541C19.5495 4.90123 19.3111 5 19.0624 5H9.68745C9.43881 5 9.20035 4.90123 9.02454 4.72541C8.84872 4.5496 8.74995 4.31114 8.74995 4.0625ZM9.68745 9.0625C9.43881 9.0625 9.20035 9.16127 9.02454 9.33709C8.84872 9.5129 8.74995 9.75136 8.74995 10C8.74995 10.2486 8.84872 10.4871 9.02454 10.6629C9.20035 10.8387 9.43881 10.9375 9.68745 10.9375H16.5624C16.8111 10.9375 17.0495 10.8387 17.2254 10.6629C17.4012 10.4871 17.4999 10.2486 17.4999 10C17.4999 9.75136 17.4012 9.5129 17.2254 9.33709C17.0495 9.16127 16.8111 9.0625 16.5624 9.0625H9.68745ZM9.68745 15C9.43881 15 9.20035 15.0988 9.02454 15.2746C8.84872 15.4504 8.74995 15.6889 8.74995 15.9375C8.74995 16.1861 8.84872 16.4246 9.02454 16.6004C9.20035 16.7762 9.43881 16.875 9.68745 16.875H12.8124C13.0611 16.875 13.2995 16.7762 13.4754 16.6004C13.6512 16.4246 13.7499 16.1861 13.7499 15.9375C13.7499 15.6889 13.6512 15.4504 13.4754 15.2746C13.2995 15.0988 13.0611 15 12.8124 15H9.68745Z" fill-rule="evenodd" clip-rule="evenodd" fill="currentColor"/>
                                    </svg>
                                    <svg class="arm_dir_temp_sorting_order_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                        <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                            <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                        </path>
                                    </svg>
                                </button>';

                                $content .= '<div class="arm_advance_sorting_filter_container">';
                                $content .= '<div class="arm_advance_sorting_filter_button_container" style="display: none;">';
                                $content .= '<button type="button" class="arm_advance_sorting_filter_button">';
                                $content .= '<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M2.5 13.3334L5.83333 16.6667L9.16667 13.3334" stroke="#99A1AF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M5.83398 16.6667V3.33337" stroke="#99A1AF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M17.5007 6.66671L14.1673 3.33337L10.834 6.66671" stroke="#99A1AF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M14.166 3.33337V16.6667" stroke="#99A1AF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                                ';
                                $content .= '</button>';
                                $content .= '</div>';
                                $content .= '<div class="arm_advance_sorting_filters_container" style="display: none;">';
                                $content .= '<dd>';
                                $content .= '<ul class="arm_directory_filter_select_list">';
                                $content .= $sort_options_markup;
                                $content .= '</ul>';
                                $content .= '</dd>';
                                $content .= '</div>';
                                $content .= '</div>';

                                $content .= '<button type="button" class="arm_advance_sorting_order_button arm_temp_sorting_order_button arm_search_btn_container ' . esc_attr( $default_order_class ) . '" tabindex="0" aria-label="' . esc_attr__( 'Sort order', 'ARMember' ) . '" onclick="arm_handle_directory_temp_sorting_order_button(this)" style="display: none;">
                                    <svg class="arm_sorting_order_img arm_sorting_order_asc" width="20" height="20" viewBox="0 0 20 20" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                    <path d="M2.77505 3.4C2.95083 3.22444 3.18911 3.12582 3.43755 3.12582C3.68599 3.12582 3.92427 3.22444 4.10005 3.4L6.60005 5.9C6.76565 6.07772 6.85581 6.31278 6.85152 6.55565C6.84724 6.79853 6.74885 7.03026 6.57708 7.20203C6.40531 7.37379 6.17358 7.47218 5.93071 7.47647C5.68783 7.48075 5.45277 7.3906 5.27505 7.225L4.37505 6.325V15.9375C4.37505 16.1861 4.27628 16.4246 4.10046 16.6004C3.92465 16.7762 3.68619 16.875 3.43755 16.875C3.18891 16.875 2.95045 16.7762 2.77464 16.6004C2.59882 16.4246 2.50005 16.1861 2.50005 15.9375V6.325L1.60005 7.225C1.42233 7.3906 1.18728 7.48075 0.944399 7.47647C0.701523 7.47218 0.469791 7.37379 0.298025 7.20203C0.126259 7.03026 0.0278688 6.79853 0.0235836 6.55565C0.0192983 6.31278 0.109452 6.07772 0.275052 5.9L2.77505 3.4ZM9.68755 15C9.43891 15 9.20045 15.0988 9.02464 15.2746C8.84882 15.4504 8.75005 15.6889 8.75005 15.9375C8.75005 16.1861 8.84882 16.4246 9.02464 16.6004C9.20045 16.7762 9.43891 16.875 9.68755 16.875H19.0626C19.3112 16.875 19.5496 16.7762 19.7255 16.6004C19.9013 16.4246 20.0001 16.1861 20.0001 15.9375C20.0001 15.6889 19.9013 15.4504 19.7255 15.2746C19.5496 15.0988 19.3112 15 19.0626 15H9.68755ZM9.68755 10.9375C9.43891 10.9375 9.20045 10.8387 9.02464 10.6629C8.84882 10.4871 8.75005 10.2486 8.75005 10C8.75005 9.75136 8.84882 9.5129 9.02464 9.33709C9.20045 9.16127 9.43891 9.0625 9.68755 9.0625H16.5626C16.8112 9.0625 17.0496 9.16127 17.2255 9.33709C17.4013 9.5129 17.5001 9.75136 17.5001 10C17.5001 10.2486 17.4013 10.4871 17.2255 10.6629C17.0496 10.8387 16.8112 10.9375 16.5626 10.9375H9.68755ZM9.68755 5C9.43891 5 9.20045 4.90123 9.02464 4.72541C8.84882 4.5496 8.75005 4.31114 8.75005 4.0625C8.75005 3.81386 8.84882 3.5754 9.02464 3.39959C9.20045 3.22377 9.43891 3.125 9.68755 3.125H12.8126C13.0612 3.125 13.2996 3.22377 13.4755 3.39959C13.6513 3.5754 13.7501 3.81386 13.7501 4.0625C13.7501 4.31114 13.6513 4.5496 13.4755 4.72541C13.2996 4.90123 13.0612 5 12.8126 5H9.68755Z" fill-rule="evenodd" clip-rule="evenodd" fill="currentColor"/>
                                    </svg>

                                    <svg class="arm_sorting_order_img arm_sorting_order_desc" width="20" height="20" viewBox="0 0 20 20" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                    <path d="M2.77495 16.6C2.95073 16.7756 3.18901 16.8742 3.43745 16.8742C3.68589 16.8742 3.92417 16.7756 4.09995 16.6L6.59995 14.1C6.69206 14.0142 6.76593 13.9107 6.81717 13.7957C6.86841 13.6807 6.89597 13.5565 6.89819 13.4307C6.90041 13.3048 6.87725 13.1797 6.8301 13.063C6.78295 12.9463 6.71277 12.8402 6.62375 12.7512C6.53472 12.6622 6.42868 12.592 6.31194 12.5448C6.19521 12.4977 6.07017 12.4745 5.94429 12.4768C5.81842 12.479 5.69427 12.5065 5.57928 12.5578C5.46428 12.609 5.36077 12.6829 5.27495 12.775L4.37495 13.675V4.0625C4.37495 3.81386 4.27618 3.5754 4.10036 3.39959C3.92455 3.22377 3.68609 3.125 3.43745 3.125C3.18881 3.125 2.95035 3.22377 2.77454 3.39959C2.59872 3.5754 2.49995 3.81386 2.49995 4.0625V13.675L1.59995 12.775C1.51412 12.6829 1.41062 12.609 1.29562 12.5578C1.18062 12.5065 1.05648 12.479 0.930601 12.4768C0.804722 12.4745 0.679686 12.4977 0.562951 12.5448C0.446216 12.592 0.340173 12.6622 0.25115 12.7512C0.162126 12.8402 0.0919458 12.9463 0.0447945 13.063C-0.00235675 13.1797 -0.0255126 13.3048 -0.0232916 13.4307C-0.0210706 13.5565 0.00648167 13.6807 0.0577216 13.7957C0.108962 13.9107 0.182839 14.0142 0.274948 14.1L2.77495 16.6ZM8.74995 4.0625C8.74995 3.81386 8.84872 3.5754 9.02454 3.39959C9.20035 3.22377 9.43881 3.125 9.68745 3.125H19.0624C19.3111 3.125 19.5495 3.22377 19.7254 3.39959C19.9012 3.5754 19.9999 3.81386 19.9999 4.0625C19.9999 4.31114 19.9012 4.5496 19.7254 4.72541C19.5495 4.90123 19.3111 5 19.0624 5H9.68745C9.43881 5 9.20035 4.90123 9.02454 4.72541C8.84872 4.5496 8.74995 4.31114 8.74995 4.0625ZM9.68745 9.0625C9.43881 9.0625 9.20035 9.16127 9.02454 9.33709C8.84872 9.5129 8.74995 9.75136 8.74995 10C8.74995 10.2486 8.84872 10.4871 9.02454 10.6629C9.20035 10.8387 9.43881 10.9375 9.68745 10.9375H16.5624C16.8111 10.9375 17.0495 10.8387 17.2254 10.6629C17.4012 10.4871 17.4999 10.2486 17.4999 10C17.4999 9.75136 17.4012 9.5129 17.2254 9.33709C17.0495 9.16127 16.8111 9.0625 16.5624 9.0625H9.68745ZM9.68745 15C9.43881 15 9.20035 15.0988 9.02454 15.2746C8.84872 15.4504 8.74995 15.6889 8.74995 15.9375C8.74995 16.1861 8.84872 16.4246 9.02454 16.6004C9.20035 16.7762 9.43881 16.875 9.68745 16.875H12.8124C13.0611 16.875 13.2995 16.7762 13.4754 16.6004C13.6512 16.4246 13.7499 16.1861 13.7499 15.9375C13.7499 15.6889 13.6512 15.4504 13.4754 15.2746C13.2995 15.0988 13.0611 15 12.8124 15H9.68745Z" fill-rule="evenodd" clip-rule="evenodd" fill="currentColor"/>
                                    </svg>
                                    <svg class="arm_dir_temp_sorting_order_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                        <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                            <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                        </path>
                                    </svg>
                                </button>';
                            
                            } else {
                                $default_order_by = 'login';
                                $default_order_by = apply_filters('arm_directory_default_order_by', $default_order_by);
                                $content .= '<input type="hidden" name="orderby" value="'.esc_attr( $default_order_by ).'">';
                                $opts['orderby'] = $default_order_by;
                            }
                            
                            $content .= '<div class="armclear"></div>';
                            $content .= '</div>';
                            $content .= '<div class="armclear"></div>';
                        }
                        $content .= '</div>';

                        //Search Filter Div Ends
                        //-------------------------------------------------------
                        $arm_body_container_template6_search_cls = "";
                        if(!empty($armSearchType)) { $arm_body_container_template6_search_cls = " arm_search_filter_type_1"; }
                        $content .='<div class="arm_body_container'.$arm_body_container_template6_search_cls.'">';
                        
                        if(!empty($armSearchType) && $searchbox)
                        {
                            $arm_search_position = 'left';
                            
                            $content .= '<div class="arm_template_container_left arm_template_advanced_search" id="arm_template_advanced_search_container">';

                            $content .= '<div class="arm_search_filter_title_div"><label class="arm_search_filter_title_label_advanced">'. esc_html__('Advance Search', 'ARMember') .'</label></div>';
                            foreach($orderedFields as $armSearchkey => $armSearchValue)
                            {

                                $armSearchFieldType = isset($armSearchValue['type']) ? $armSearchValue['type'] : '';
                                $armSearchFieldId = isset($armSearchValue['id']) ? $armSearchValue['id'] : '';
                                $armSearchFieldLabel = isset($armSearchValue['label']) ? stripslashes_deep($armSearchValue['label']) : '';
                                $armSearchFieldId = 'arm_advance_search_'.$armSearchFieldId.'_'.$randomTempID;

                                if($armSearchFieldType=='profile_cover')
                                {
                                    continue;
                                }
                                
                                $arm_search_field_item = '<div class="arm_search_filter_field_item_'.$arm_advanced_search_position.'" armSearchFieldType='.esc_attr($armSearchFieldType).'>';
                                
                                $arm_search_field_item_label_start = '<div class="arm_dir_filter_label">';
                                $arm_search_field_item_label_end = '</div>';

                                $arm_search_field_item_input_start = '<div class="arm_dir_filter_input">';
                                $arm_search_field_item_input_end = '</div>';

                                if( $armSearchFieldType == "text" || $armSearchFieldType == "url" || $armSearchFieldType == "textarea")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label" for="'.esc_attr($armSearchFieldId).'">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;
                                    
                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<input type="text" name="arm_directory_field_list['.esc_attr($armSearchkey).']" aria-label="'.esc_attr($armSearchFieldLabel).'" id="'.esc_attr($armSearchFieldId).'" style="padding:10px 10px">'.$arm_search_field_item_input_end;
                                }
                                else if($armSearchFieldType == "date")
                                {
                                    if( !wp_script_is('arm_bootstrap_datepicker_with_locale_js','enqueued')){
                                        wp_enqueue_script('arm_bootstrap_datepicker_with_locale_js');
                                    }
                                    $arm_search_field_item .= '<div class="arm_datetimepicker_field">';
                                    $armform = new ARM_Form();
                                    $userRegForm = $arm_member_forms->arm_get_single_member_forms('101');
                                    $arm_exists_form = $armform->arm_is_form_exists('101');
                                    if ($arm_exists_form) {
                                        $armform->init((object) $userRegForm);
                                    }
                                    $formSettings = $armform->settings;
                                    
                                    $dateFormatTypes = array(
                                        'm/d/Y' => 'MM/DD/YYYY',
                                        'd/m/Y' => 'DD/MM/YYYY',
                                        'Y/m/d' => 'YYYY/MM/DD',
                                        'M d, Y' => 'MMM DD, YYYY',
                                        'd M, Y' => 'DD MMM, YYYY',
                                        'Y, M d' => 'YYYY, MMM DD',
                                        'F d, Y' => 'MMMM DD, YYYY',
                                        'd F, Y' => 'DD MMMM, YYYY',
                                        'Y, F d' => 'YYYY, MMMM DD',
                                        'Y-m-d'  => 'YYYY-MM-DD'
                                    );
                                    $dateFormat = $dateFormatTypes[$formSettings['date_format']];
                                    $showTimePicker = '0';
                                    if (!empty($formSettings['show_time'])) {
                                        $showTimePicker = $formSettings['show_time'];
                                    }
                                    $calLocalization = '';
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label" for="'.esc_attr($armSearchFieldId).'">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;

                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<input type="text" name="arm_directory_field_list['.esc_attr($armSearchkey).']" class="arm_front_filter_datepicker arm_datepicker arm_datepicker_front" id="'.esc_attr($armSearchFieldId).'" data-dateformat="' . esc_attr($dateFormat) . '" data-date_field="arm_date_field_101" data-show_timepicker="' . esc_attr($showTimePicker) . '" data-cal_localization="' . esc_attr($calLocalization) . '">'.$arm_search_field_item_input_end;
                                    $arm_search_field_item .= '</div>';
                                }
                                else if($armSearchFieldType == "email")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;
                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<input type="email" name="arm_directory_field_list['.esc_attr($armSearchkey).']" aria-label="'.esc_attr($armSearchFieldLabel).'" id="'.esc_attr($armSearchFieldId).'" style="padding:10px 10px">'.$arm_search_field_item_input_end;
                                }
                                else if($armSearchFieldType == "radio")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;
                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<div class="arm_search_filter_radio">';
                                    foreach($armSearchValue['options'] as $armSearchOptKey => $armSearchOptValue)
                                    {
                                        $armRadioLabelValue = $armSearchOptValue;
                                        $armRadioValue = $armSearchOptValue;
                                        if(strpos($armSearchOptValue, ':') !== false)
                                        {
                                            $armRadioValue = explode(':', $armSearchOptValue);
                                            $armRadioValue = end($armRadioValue);
                                            $armRadioLabelValue = substr($armSearchOptValue, 0, strrpos($armSearchOptValue, ':'));
                                        }
                                        $arm_search_field_item .= '<div class="arm_radio_field_div">';
                                        $arm_search_field_item .= '<input type="radio" name="arm_directory_field_list['.esc_attr($armSearchkey).']" placeholder="'.esc_attr($armSearchValue['placeholder']).'" id="'.esc_attr($armSearchFieldId).'_'.esc_attr($armSearchOptKey).'" value="'.esc_attr($armRadioValue).'">';

                                        $arm_search_field_item .= '<label class="arm_search_filter_field_radio_item_label" for="'.esc_attr($armSearchFieldId).'_'.esc_attr($armSearchOptKey).'">'. wp_unslash( $armRadioLabelValue ) .'</label>';
                                        $arm_search_field_item .= '</div>';
                                    }
                                    $arm_search_field_item .= '</div>'.$arm_search_field_item_input_end;
                                }
                                else if($armSearchFieldType == "checkbox")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start.'<label class="arm_search_filter_field_item_label">'.$armSearchFieldLabel.'</label>'.$arm_search_field_item_label_end;
                                    $arm_search_field_item .= $arm_search_field_item_input_start.'<div class="arm_search_filter_chk">';
                                    foreach($armSearchValue['options'] as $armSearchOptKey => $armSearchOptValue)
                                    {
                                        $armChkLabelValue = $armSearchOptValue;
                                        $armChkValue = $armSearchOptValue;
                                        if(strpos($armSearchOptValue, ':') !== false)
                                        {
                                            $armChkValue = explode(':', $armSearchOptValue);
                                            $armChkValue = end($armChkValue);
                                            $armChkLabelValue = substr($armSearchOptValue, 0, strrpos($armSearchOptValue, ':'));
                                        }
                                        
                                        $arm_search_field_item .= '<div class="arm_chk_field_div">';
                                        $arm_search_field_item .= '<input type="checkbox" name="arm_directory_field_list['.esc_attr($armSearchkey).'][]" id="'.esc_attr($armSearchFieldId).'_'.esc_attr($armSearchOptKey).'" value="'.esc_attr($armChkValue).'">';

                                        $arm_search_field_item .= '<label class="arm_search_filter_field_radio_item_label" for="'.$armSearchFieldId.'_'.esc_attr($armSearchOptKey).'">'. wp_unslash( $armChkLabelValue ) .'</label>';
                                        $arm_search_field_item .= '</div>';
                                    }
                                    $arm_search_field_item .= '</div>'.$arm_search_field_item_input_end;
                                }
                                else if ($armSearchFieldType == "select")
                                {
                                    $arm_search_field_item .= $arm_search_field_item_label_start .
                                        '<label class="arm_search_filter_field_item_label" for="' . esc_attr($armSearchFieldId) . '">' .
                                        $armSearchFieldLabel .
                                        '</label>' .
                                        $arm_search_field_item_label_end;
                                
                                    $arm_search_field_item .= $arm_search_field_item_input_start;

                                        $first_value = '';
                                        $first_label = '';
                                        $options_markup = '';
                                    
                                        foreach ($armSearchValue['options'] as $key => $opt) {
                                            $opt = strip_tags($opt);
                                            $label = $opt;
                                            $value = $opt;
                                    
                                            if (strpos($opt, ':') !== false) {
                                                $opt = strip_tags($opt);
                                                $parts = explode(':', $opt);
                                                $value = end($parts);
                                                $label = substr($opt, 0, strrpos($opt, ':'));
                                            }
                                    
                                            if ($key === 0) {
                                                $first_value = $value;
                                                $first_label = $label;
                                            }
                                    
                                            $options_markup .= '<li class="arm_directory_filter_option" data-label="' . esc_attr( wp_unslash( $label ) ) . '" data-value="' . esc_attr( wp_unslash( $value ) ) . '">' . esc_html( wp_unslash( $label ) ) . '</li>';
                                        }
                                    
                                        if (empty($armCurrentValue) && $first_value !== '') {
                                            $armCurrentValue = $first_value;
                                            $armCurrentLabel = $first_label;
                                        }
                                    
                                        if (empty($armCurrentLabel)) {
                                            $armCurrentLabel = $first_label;
                                        }
                                    
                                        $arm_search_field_item .= '<input class="arm-selectpicker-input-control" style="display:contents; opacity:0" type="text" id="' . esc_attr($armSearchFieldId) . '" name="arm_directory_field_list[' . esc_attr($armSearchkey) . ']" value="' . esc_attr( wp_unslash( $armCurrentValue ) ) . '" />';
                                        $arm_search_field_item .= '<dl class="arm_selectbox column_level_dd arm_member_form_dropdown arm_directory_filter_select arm-df__dropdown-control">';
                                        $arm_search_field_item .= '<dt tabindex="0"><span class="arm_no_auto_complete">' . esc_html( wp_unslash( $armCurrentLabel ) ) . '</span><i class="armfa armfa-caret-down armfa-lg"></i></dt>';
                                        $arm_search_field_item .= '<dd><ul data-id="' . esc_attr($armSearchFieldId) . '" style="display:none;">';
                                        $arm_search_field_item .= $options_markup;
                                        $arm_search_field_item .= '</ul></dd>';
                                        $arm_search_field_item .= '</dl>';
                                    

                                
                                    $arm_search_field_item .= $arm_search_field_item_input_end;
                                }
                                
                                $arm_search_field_item .= '</div>';
                                
                                $content .= $arm_search_field_item;
                            }
                                
                                if ($searchbox) {

                                $arm_directory_filter_btn_content = "";
                                //if(!empty($armSearchType)){
                                    $arm_directory_search_button = isset($common_messages['arm_directory_search_button']) ? $common_messages['arm_directory_search_button'] : esc_html__('Search','ARMember');
                                    $arm_directory_reset_button = isset($common_messages['arm_directory_reset_button']) ? $common_messages['arm_directory_reset_button'] : esc_html__('Reset','ARMember');
                                    $arm_directory_filter_btn_content .= '<div class="arm_button_search_filter_btn_div arm_button_search_filter_btn_div_'.esc_attr($arm_search_position).'">';
                                        $arm_directory_filter_btn_content .= '
                                        <button type="button" class="arm_directory_search_btn arm_search_btn_container" style="margin-left:10px; width:80px;" onclick="arm_handle_directory_temp_search_button(this)">
                                            <span>' . $arm_directory_search_button . '</span>
                                            <svg class="arm_dir_temp_search_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                                <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                                    <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                                </path>
                                            </svg>
                                        </button>';
                                        $arm_directory_filter_btn_content .= '
                                        <button type="button" class="arm_directory_clear_btn arm_directory_search_btn arm_search_btn_container" style="width:80px; margin:0 auto;" onclick="arm_handle_directory_temp_clear_button(this)">
                                            <span>' . $arm_directory_reset_button . '</span>
                                            <svg class="arm_dir_temp_clear_loader_img" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" aria-hidden="true" style="display:none;">
                                                <path d="M10.72,19.9a8,8,0,0,1-6.5-9.79A7.77,7.77,0,0,1,10.4,4.16a8,8,0,0,1,9.49,6.52A1.54,1.54,0,0,0,21.38,12h.13a1.37,1.37,0,0,0,1.38-1.54,11,11,0,1,0-12.7,12.39A1.54,1.54,0,0,0,12,21.34h0A1.47,1.47,0,0,0,10.72,19.9Z">
                                                    <animateTransform attributeName="transform" type="rotate" dur="0.8s" values="0 12 12;360 12 12" repeatCount="indefinite"/>
                                                </path>
                                            </svg>
                                        </button>';

                                    $arm_directory_filter_btn_content .= '</div>';
                                //}

                                $content .= '<div class="arm_directory_search_wrapper_left">';
                                $content .= $arm_directory_filter_btn_content;
                                $content .= '</div>';
                            } else {
                                $content .= '<input type="hidden" name="search" value="">';
                            }

                               
                               $content .= '</div>';
                        }

                        if(!empty($armSearchType) && $searchbox)
                        {
                            $content .= '<div class="arm_template_container_top arm_template_container arm_directory_container arm_directory_container_'.esc_attr($arm_search_position).'_multi" id="arm_template_container_' . esc_attr($randomTempID) . '">';
                        }
                        else
                        {
                            $content .= '<div class="arm_template_container_top arm_template_container arm_directory_container arm_directory_container_'.$arm_search_position.'" id="arm_template_container_' . esc_attr($randomTempID) . '">';
                        }

                        $content .= $arm_members_directory->arm_get_directory_members($temp_data, $opts);
                        /* Template Arguments Inputs */
                        foreach (array('id', 'type', 'user_id', 'role', 'order', 'per_page', 'pagination', 'sample', 'is_preview', 'default_search_field', 'default_search_value') as $k) 
                        {
                            $arm_default_val_attr = ( 'order' === $k ) ? ' data-default_val="' . esc_attr( $opts[$k] ) . '"' : '';
                            $content .= '<input type="hidden" class="arm_temp_field_' . esc_attr($k) . '" name="' . esc_attr($k) . '" value="' . esc_attr($opts[$k]) . '"' . $arm_default_val_attr . '>';
                        }
                        if(!empty($template_data))
                        {
                            $content .= "<input type='hidden' class='arm_temp_field_temp_data' name='temp_data' value='" . maybe_serialize((array)$template_data) . "'>";
                        }
                        
                        $nonce = wp_create_nonce('arm_wp_nonce');
                        $content .='<input type="hidden" name="arm_wp_nonce" value='.esc_attr( $nonce ).'>';
                        $content .='<input type="hidden" name="arm_wp_nonce_check" value="1">';
                        $content .= '</div>';

                        $content .='</div>';
                        
                        $content .= '</div>';
                        $content .= '</form>';
                    }

                    if( $type == 'directory' ){
                        $content .= '</div>';  
                    }                 
                                       
                    $content .= '<div class="armclear"></div>';
                    $content = apply_filters('arm_change_content_after_display_profile_and_directory', $content, $opts);
                }
            }
            $ARMember->arm_check_font_awesome_icons($content);

            $inbuild = '';
            $hiddenvalue = '';
            
            global $arm_members_activity, $arm_version;
            $arm_request_version = get_bloginfo('version');
            $setact = 0;
            global $check_version;
            $setact = $arm_members_activity->$check_version();

            if($setact != 1)
                $inbuild = " (U)";

            $hiddenvalue = '  
            <!--Plugin Name: ARMember    
                Plugin Version: ' . get_option('arm_version') . ' ' . $inbuild . '
                Developed By: Repute Infosystems
                Developer URL: http://www.reputeinfosystems.com/
            -->';
            $content = do_shortcode($content);
            $content = $this->arm_com_escape_all_shortcodes($content.$hiddenvalue);
            $content = $this->arm_com_descaped_all_shortcodes($content);
            return $content;
            
        }

        /**
         * Transaction AJAX Pagination Content
         */
        function arm_transaction_paging_action() {
            global $wpdb, $ARMember, $arm_global_settings, $arm_members_directory, $arm_members_class;
            $posted_data = array_map( array( $ARMember, 'arm_recursive_sanitize_data' ), $_POST ); //phpcs:ignore
            if (isset($posted_data['action']) && $posted_data['action'] == 'arm_transaction_paging_action') {
                unset($posted_data['action']);
                $ARMember-> arm_check_user_cap('',0,1);//phpcs:ignore --Reason:Verifying nonce
                if (!empty($posted_data)) {
                    $shortcode_param = '';
                    foreach ($posted_data as $k => $v) {
                        $shortcode_param .= $k . '="' . $v . '" ';
                    }

                    $shortcode_param = str_replace( '[' , '&#10635', $shortcode_param);
					$shortcode_param = str_replace(']' , '&#10636', $shortcode_param);

                    $arm_return_content = do_shortcode("[arm_member_transaction $shortcode_param]");

                    if($posted_data['is_paid_post']==1){
                        $arm_return_content = do_shortcode("[arm_paid_post_member_transaction $shortcode_param]");    
                    }

                    $arm_return_content = apply_filters('arm_filter_transaction_paging_content', $arm_return_content, $posted_data, $shortcode_param);
                    echo $arm_return_content; //phpcs:ignore
                    
                    exit;
                }
            }
        }

        function arm_membership_paging_action() {
            global $wpdb, $ARMember, $arm_global_settings, $arm_members_directory, $arm_members_class;
            if (isset($_POST['action']) && $_POST['action'] == 'arm_membership_paging_action') {//phpcs:ignore
                $ARMember->arm_check_user_cap('',0,1);//phpcs:ignore --Reason:Verifying nonce
                unset($_POST['action']);//phpcs:ignore
                if (!empty($_POST)) {//phpcs:ignore
                    $shortcode_param = '';
                    foreach ($_POST as $k => $v) {//phpcs:ignore
                        $shortcode_param .= htmlentities(sanitize_text_field( $k )) . '="' . htmlentities(sanitize_text_field( $v )) . '" ';
                    }

                    $shortcode_param = str_replace( '[' , '&#10635', $shortcode_param);
                    $shortcode_param = str_replace(']' , '&#10636', $shortcode_param);

                    $arm_return_content = do_shortcode("[arm_membership $shortcode_param]");

                    if($_POST['is_paid_post']==1){//phpcs:ignore
                        $arm_return_content = do_shortcode("[arm_purchased_paid_post_list $shortcode_param]");
                    }

                    $arm_return_content = apply_filters('arm_filter_membership_paging_content', $arm_return_content, $_POST, $shortcode_param);//phpcs:ignore
                    echo $arm_return_content; //phpcs:ignore
                    
                    exit;
                }
            }
        }

        function arm_member_transaction_func($atts, $content, $tag) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            /* ====================/.Begin Set Shortcode Attributes./==================== */
            $default_transaction_fields =  esc_html__('Invoice ID', 'ARMember') . ',' . esc_html__('Plan', 'ARMember') . ',' . esc_html__('Payment Gateway', 'ARMember') . ',' . esc_html__('Transaction Status', 'ARMember').',';
            $defaults = array(
                'user_id' => '',
                'title' => esc_html__('Transactions', 'ARMember'),
                'current_page' => 0,
                'per_page' => 5,
                'message_no_record' => esc_html__('No transactions found.', 'ARMember'),
                'label' => 'invoice_id,plan,payment_gateway,transaction_status,arm_payment_expand',
                'value' => $default_transaction_fields,
                'display_invoice_button' => 'true',
                'view_invoice_text' => esc_html__('View Invoice', 'ARMember'),
                'view_invoice_css' => '',
                'view_invoice_hover_css' => '',
                'order_id_text' => esc_html__('Order ID', 'ARMember'),
                'arm_member_panel'=> 0
            );

            /* Extract Shortcode Attributes */
            $args = shortcode_atts($defaults, $atts, $tag);
            $args = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $args ); //phpcs:ignore
            extract($args);

            $ARMember->arm_session_start();

            $current_page = intval($current_page);
            $per_page = intval($per_page);
            $per_page = ($per_page > 0) ? $per_page : 5;
            
            /* ====================/.End Set Shortcode Attributes./==================== */
            global $wp, $wpdb, $current_user, $current_site, $arm_errors, $ARMember, $arm_transaction, $arm_global_settings, $arm_subscription_plans, $arm_payment_gateways, $bpopup_loaded, $arm_invoice_tax_feature;
            $arm_invoice_tax_feature = get_option('arm_is_invoice_tax_feature', 0);
            $bpopup_loaded = 1;
            $date_format = $arm_global_settings->arm_get_wp_date_format();
            $date_time_format = $arm_global_settings->arm_get_wp_date_time_format();
            $labels = explode(',', rtrim($args['label'], ','));
            $values = explode(',', rtrim($args['value'], ','));

            $arm_panel_labels = array();
            $arm_no_expand_cls = '';
            if( !empty($args['arm_member_panel']) && count($labels) > 3){
                $arm_panel_labels = array_slice($labels, 0, 3);
                array_push($arm_panel_labels,'action_button');               
            }
            else{
                $arm_no_expand_cls = 'arm_no_expand_rows';
            }

            if (is_user_logged_in()) {
                if(current_user_can('arm_manage_members') && is_admin())
                {
                    $user_id = intval($args['user_id']);
                }
                else {
                    $user_id = get_current_user_id();
                }
                
                if (!wp_style_is('arm_lite_form_style_css', 'enqueued')) {
                    wp_enqueue_style('arm_lite_form_style_css');
                }
                if (!wp_style_is('arm_form_style_css', 'enqueued')) {
                    wp_enqueue_style('arm_form_style_css');
                }
                $transaction_container_class = 'arm_transactions_container';
                $is_paid_post = 0;

                if($tag=="arm_paid_post_member_transaction"){
                    $is_paid_post = 1;
                    $transaction_container_class = 'arm_paid_post_transactions_container';
                }

                $all_transactions = $arm_subscription_plans->arm_member_payments($user_id, $is_paid_post, $current_page, $per_page);
                $trans_count = $all_transactions['total'];
                $transactions = $all_transactions['payments'];

                $content = apply_filters('arm_before_member_transaction_shortcode_content', $content, $args);
                $content .= "<div class='{$transaction_container_class} arm_shortcode_grid_container' id='arm_tm_container'>";
                $frontfontstyle = $arm_global_settings->arm_get_front_font_style();
                $content .=!empty($frontfontstyle['google_font_url']) ? '<link id="google-font" rel="stylesheet" type="text/css" href="' . $frontfontstyle['google_font_url'] . '" />' : ''; //phpcs:ignore
                $content .= '<style type="text/css">';
                $transactionsWrapperClass = ".{$transaction_container_class}";

                if (empty($view_invoice_css)) {
                    $content .= " $transactionsWrapperClass .arm_transaction_list_item .arm_view_invoice_button{ text-transform: none; " . $frontfontstyle['frontOptions']['button_font']['font'] . "}";
                } else {
                    $content .= " $transactionsWrapperClass .arm_transaction_list_item .arm_view_invoice_button{" . $this->arm_br2nl($view_invoice_css) . "}";
                }

                if (empty($view_invoice_hover_css)) {
                    $content .= " $transactionsWrapperClass .arm_transaction_list_item .arm_view_invoice_button:hover{" . $frontfontstyle['frontOptions']['button_font']['font'] . "}";
                } else {
                    $content .= " $transactionsWrapperClass .arm_transaction_list_item .arm_view_invoice_button:hover{" . $this->arm_br2nl($view_invoice_hover_css) . "}";
                }
               
                $content .= '</style>';
                if (!empty($title)) {
                    $content .= '<div class="arm_transactions_heading_main arm_shortcode_grid_heading_main" id="arm_tm_heading_main">' . esc_html($title) . '</div>';
                    $content .= '<div class="armclear"></div>';
                }

                $formRandomID                  = '1_' . arm_generate_random_code();

                $content .= '<form method="POST" action="#" class="arm_transaction_form_container" data-random-id="' . esc_attr($formRandomID) . '">';
                $content .= '<input type="hidden" name="is_paid_post" value="'.esc_attr($is_paid_post).'">';
                $content .= '<div class="arm_template_loading" style="display: none;"><img src="' . MEMBERSHIPLITE_IMAGES_URL . '/loader.gif" alt="Loading.."></div>';
                $content .= "<div class='arm_transactions_wrapper arm_shortcode_grid_container' id='arm_tm_wrapper'>";
                $all_global_settings = $arm_global_settings->arm_get_all_global_settings();
                $general_settings = $all_global_settings['general_settings'];
                $enable_tax= isset($general_settings['enable_tax']) ? $general_settings['enable_tax'] : 0;
                if (!empty($transactions)) {
                    $global_currency = $arm_payment_gateways->arm_get_global_currency();
                    $all_currencies = $arm_payment_gateways->arm_get_all_currencies();
                    $global_currency_sym = isset($all_currencies) ? $all_currencies[strtoupper($global_currency)] : '';
                    if (is_rtl()) {
                        $is_transaction_class_rtl = 'is_transaction_class_rtl';
                    } else {
                        $is_transaction_class_rtl = '';
                    }
                    $content .= "<div class='arm_transaction_content " . esc_attr($is_transaction_class_rtl) . "  arm_shortcode_grid_content' id='arm_tm_content' style='overflow-x: auto;'>";
                    $content .= "<table class='arm_user_transaction_list_table arm_front_grid arm_shortcode_grid_table' id='arm_tm_table' cellpadding='0' cellspacing='0' border='0'>";
                    $content .= "<thead>";
                    $content .= "<tr class='arm_transaction_list_header arm_shortcode_grid_table_header' id='arm_tm_list_header'>";
                    $has_transaction_id = true;
                    $has_invoice_id = true;
                    $has_plan = true;
                    $has_payment_gateway = true;
                    $has_payment_type = true;
                    $has_transaction_status = true;
                    $has_amount = true;
                    $has_used_coupon_code = true;
                    $has_used_coupon_discount = true;
                    $has_payment_date = true;
                    $has_tax_percentage = true;
                    $has_tax_amount = true;
                    $has_action = false;
                    $has_txn_expand = true;
                    $expand_col_lbl = array();
                    $expand_col_val = array();

                    if($display_invoice_button == 'true' && $arm_invoice_tax_feature == 1){
                        $has_action = true;
                    }

                    if (in_array('transaction_id', $labels)) {
                        $label_key = array_search('transaction_id', $labels);
                        $l_transID = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Transaction ID', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('transaction_id',$arm_panel_labels))
                        {
                            $has_transaction_id = false;
                            $expand_col_lbl['transaction_id'] = $l_transID;
                        }
                    } else {
                        $has_transaction_id = false;
                    }
                    if (in_array('invoice_id', $labels)) {
                        $label_key = array_search('invoice_id', $labels);
                        $l_invID = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Invoice ID', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('invoice_id',$arm_panel_labels))
                        {
                            $has_invoice_id = false;
                            $expand_col_lbl['invoice_id'] = $l_invID;
                        }
                    } else {
                        $has_invoice_id = false;                       
                    }

                    if (in_array('plan', $labels)) {
                        $label_key = array_search('plan', $labels);
                        $l_plan = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Plan', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('plan',$arm_panel_labels))
                        {
                            $has_plan = false;
                            $expand_col_lbl['plan'] = $l_plan;
                        }
                    } else {
                        $has_plan = false;
                    }
                    if (in_array('payment_gateway', $labels)) {
                        $label_key = array_search('payment_gateway', $labels);
                        $l_pg = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Payment Gateway', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('payment_gateway',$arm_panel_labels))
                        {
                            $has_payment_gateway = false;
                            $expand_col_lbl['payment_gateway'] = $l_pg;
                        }
                    } else {
                        $has_payment_gateway = false;
                    }

                    if (in_array('payment_type', $labels)) {
                        $label_key = array_search('payment_type', $labels);
                        $l_pType = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Payment Type', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('payment_type',$arm_panel_labels))
                        {
                            $has_payment_type = false;
                            $expand_col_lbl['payment_type'] = $l_pType;
                        }
                    } else {
                        $has_payment_type = false;
                    }
                    if (in_array('transaction_status', $labels)) {
                        $label_key = array_search('transaction_status', $labels);
                        $l_transStatus = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Transaction Status', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('transaction_status',$arm_panel_labels))
                        {
                            $has_transaction_status = false;
                            $expand_col_lbl['transaction_status'] = $l_transStatus;
                        }
                    } else {
                        $has_transaction_status = false;
                    }
                    if (in_array('amount', $labels)) {
                        $label_key = array_search('amount', $labels);
                        $l_amount = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Amount', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('amount',$arm_panel_labels))
                        {
                            $has_amount = false;
                            $expand_col_lbl['amount'] = $l_amount;
                        }
                    } else {
                        $has_amount = false;
                    }
                    if (in_array('used_coupon_code', $labels)) {
                        $label_key = array_search('used_coupon_code', $labels);
                        $l_coupon = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Used Coupon Code', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('used_coupon_code',$arm_panel_labels))
                        {
                            $has_used_coupon_code = false;
                            $expand_col_lbl['used_coupon_code'] = $l_coupon;
                        }
                    } else {
                        $has_used_coupon_code = false;                       
                    }
                    if (in_array('used_coupon_discount', $labels)) {
                        $label_key = array_search('used_coupon_discount', $labels);
                        $l_couponDiscount = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Used Coupon Discount', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('used_coupon_discount',$arm_panel_labels))
                        {
                            $has_used_coupon_discount = false;
                            $expand_col_lbl['used_coupon_discount'] = $l_couponDiscount;
                        }
                    } else {
                        $has_used_coupon_discount = false;
                    }
                    if (in_array('payment_date', $labels)) {
                        $label_key = array_search('payment_date', $labels);
                        $l_pDate = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Payment Date', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('payment_date',$arm_panel_labels))
                        {
                            $has_payment_date = false;
                            $expand_col_lbl['payment_date'] = $l_pDate;
                        }
                    } else {
                        $has_payment_date = false;                       
                    }
                    if (in_array('tax_percentage', $labels)) {
                        $label_key = array_search('tax_percentage', $labels);
                        $l_tPer = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('TAX Percentage', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('tax_percentage',$arm_panel_labels))
                        {
                            $has_tax_percentage = false;
                            $expand_col_lbl['tax_percentage'] = $l_tPer;
                        }
                    } else {
                        $has_tax_percentage = false;
                    }
                    if (in_array('tax_amount', $labels)) {
                        $label_key = array_search('tax_amount', $labels);
                        $l_pAmt = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('TAX Amount', 'ARMember');                       
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('tax_amount',$arm_panel_labels))
                        {
                            $has_tax_amount = false;
                            $expand_col_lbl['tax_amount'] = $l_pAmt;
                        }
                    } else {
                        $has_tax_amount = false;
                    }
                    if (!empty($args['arm_member_panel']) && !empty($expand_col_lbl)) {
                        $label_key = array_search('arm_member_panel', $labels);
                        $l_pAmt = '';
                    } else {
                        $has_txn_expand = false;
                    }
                    if ($has_txn_expand):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_payment_expand'></th>";
                    endif;
                    if ($has_transaction_id) :
                        $content .= "<th class='arm_transaction_th' id='arm_tm_transid'>{$l_transID}</th>";
                    endif;
                    if ($has_invoice_id) :
                        $content .= "<th class='arm_transaction_th' id='arm_tm_invid'>{$l_invID}</th>";
                    endif;
                    if ($has_plan):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_plan'>{$l_plan}</th>";
                    endif;
                    if ($has_payment_gateway):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_payment_gateway'>{$l_pg}</th>";
                    endif;
                    if ($has_payment_type):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_payment_type'>{$l_pType}</th>";
                    endif;
                    if ($has_transaction_status):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_status'>{$l_transStatus}</th>";
                    endif;
                    if ($has_amount):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_amount'>{$l_amount}</th>";
                    endif;
                    if ($has_used_coupon_code):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_used_coupon_code'>{$l_coupon}</th>";
                    endif;
                    if ($has_used_coupon_discount):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_used_coupon_discount'>{$l_couponDiscount}</th>";
                    endif;
                    if ($has_payment_date):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_payment_date'>{$l_pDate}</th>";
                    endif;

                    if($enable_tax){
                    if ($has_tax_percentage):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_tax_percentage'>{$l_tPer}</th>";
                    endif;
                       
                    if ($has_tax_amount):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_tax_amount'>{$l_pAmt}</th>";
                    endif;
                    }
                    if ($has_action):
                        if (!empty($atts['arm_member_panel'])) {
                            $content .= "";
                        } else {
                            $content .= "<th class='arm_transaction_th' id='arm_tm_payment_action'></th>";
                        }
                    endif;
                    
                    $content .= "</tr>";
                    $content .= "</thead>";
                    foreach ($transactions as $transaction) {
                        $transaction = (object)$transaction;
                        $transaction->arm_transaction_id = !empty($transaction->arm_transaction_id) ? wp_unslash($transaction->arm_transaction_id) : '';

                        $content .="<tr class='arm_transaction_list_item arm_shortcode_grid_list_item ".$arm_no_expand_cls."' id='arm_transaction_list_item_" . esc_attr($transaction->arm_transaction_id) . "' data-invoice_id = '".$transaction->arm_log_id."'>";
                        if ($has_txn_expand){

                            $content .= "<td data-label='".esc_attr__('Payment Action', 'ARMember')."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' class='arm_panel_grid_list_item_expand' data-txm_id='".esc_attr($transaction->arm_transaction_id)."'><svg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16' fill='none'><path d='M6 4L10 8L6 12' stroke-width='1.3' stroke='#576582' stroke-linecap='round' stroke-linejoin='round'/></svg></td>";
                        }                       
                        if ($has_transaction_id){
                            
                            $content .="<td data-label='".esc_attr($l_transID)."' data-field_data='transaction_id'>";
                            if (!empty($transaction->arm_transaction_id)) {
                                $content .= $transaction->arm_transaction_id;
                                if(!empty($transaction->arm_2checkout_order_id))
                                {
                                    $arm_order_id = '<b>'.$order_id_text.':</b> '.$transaction->arm_2checkout_order_id;
                                    $content .= '<br>'.$arm_order_id;
                                }
                            }
                            $content .="</td>";
                        }
                        else{
                            if (!empty($transaction->arm_transaction_id)) {
                                $txn_id = $transaction->arm_transaction_id;
                                if(!empty($transaction->arm_2checkout_order_id))
                                {
                                    $arm_order_id = '<b>'.$order_id_text.':</b> '.$transaction->arm_2checkout_order_id;
                                    $txn_id .= '<br>'.$arm_order_id;
                                }
                            }
                            $expand_col_val['transaction_id'] = $txn_id;
                        }
                        if ($has_invoice_id){

                            $log_type = ($transaction->arm_payment_gateway == 'bank_transfer') ? 'bt_log' : 'other';

                            $arm_invoice_id = $transaction->arm_invoice_id;

                            $arm_is_allow_invoice = 0;
                            $arm_is_allow_invoice = apply_filters('arm_is_allowed_view_transaction_invoice', $arm_is_allow_invoice, $transaction);

                            if(($transaction->arm_payment_status == 'success' || $transaction->arm_payment_status==1 || !empty($arm_is_allow_invoice) ) && $arm_invoice_tax_feature == 1 ){
                                $content .="<td data-label='".esc_attr($l_invID)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' data-field_data='invoice_id'><a class='armhelptip arm_front_invoice_detail' href='javascript:void(0)' data-log_type='" . esc_attr($log_type) . "' data-log_id='" . esc_attr($transaction->arm_log_id) . "' title='" . esc_attr__('View Invoice', 'ARMember') . "'>" . wp_unslash( $arm_invoice_id ) . "</a></td>";
                            }
                            else{
                                $content .="<td data-label='".esc_attr($l_invID)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' data-field_data='invoice_id'>" . wp_unslash( $arm_invoice_id )  . "</td>";
                            }
                        }
                        else{
                            $log_type = ($transaction->arm_payment_gateway == 'bank_transfer') ? 'bt_log' : 'other';
                            $arm_invoice_id = $transaction->arm_invoice_id;
                            if($arm_invoice_tax_feature == 1 ){
                                $arm_invoice_id ="<a class='armhelptip arm_front_invoice_detail' href='javascript:void(0)' data-log_type='" . esc_attr($log_type) . "' data-log_id='" . esc_attr($transaction->arm_log_id) . "' title='" . esc_attr__('View Invoice', 'ARMember') . "'>" . wp_unslash( $arm_invoice_id ) . "</a>";
                            }
                            else{
                                $arm_invoice_id ="<td data-label='".esc_attr($l_invID)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' data-field_data='invoice_id'>" . wp_unslash( $arm_invoice_id ) . "</td>";
                            }
                            
                            $expand_col_val['invoice_id'] = $arm_invoice_id;
                        }                       
                        if ($has_plan){

                            $content .="<td data-label='".esc_attr($l_plan)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' data-field_data='plan'>";
                             if($is_paid_post==1)
                             {
                                $planData = arm_get_user_meta($user_id, 'arm_user_plan_' . $transaction->arm_plan_id, true);
                                $curPlanDetail = !empty($planData['arm_current_plan_detail']) ? $planData['arm_current_plan_detail'] : '';

                                if (!empty($curPlanDetail)) {
                                    $plan_info = new ARM_Plan(0);
                                    $plan_info->init((object) $curPlanDetail);
                                } else {
                                    $plan_info = new ARM_Plan($transaction->arm_plan_id);
                                }
                                $arm_paid_post_id = !empty($plan_info->isPaidPost) ? $plan_info->isPaidPost : 0;
                                if(isset($plan_info->name)){
                                    $plan_info->name = apply_filters('arm_modify_membership_plan_name_external',$plan_info->name,$arm_paid_post_id);
                                }
                                $content .= "<a href=".esc_url(get_permalink($arm_paid_post_id))." target='_blank'>" . wp_unslash($plan_info->name) . "</a>";  
                            } else {
                                $content .= $transaction->arm_plan;
                            }

                            $content .="</td>";
                        } else {
                            $txn_plan_name = '';
                            if($is_paid_post==1)
                             {
                                $planData = arm_get_user_meta($user_id, 'arm_user_plan_' . $transaction->arm_plan_id, true);
                                $curPlanDetail = !empty($planData['arm_current_plan_detail']) ? $planData['arm_current_plan_detail'] : '';

                                if (!empty($curPlanDetail)) {
                                    $plan_info = new ARM_Plan(0);
                                    $plan_info->init((object) $curPlanDetail);
                                } else {
                                    $plan_info = new ARM_Plan($transaction->arm_plan_id);
                                }
                                $arm_paid_post_id = !empty($plan_info->isPaidPost) ? $plan_info->isPaidPost : 0;
                                if(isset($plan_info->name)){
                                    $plan_info->name = apply_filters('arm_modify_membership_plan_name_external',$plan_info->name,$arm_paid_post_id);
                                }
                                $$txn_plan_name = "<a href=".esc_url(get_permalink($arm_paid_post_id))." target='_blank'>" . wp_unslash($plan_info->name) . "</a>";  
                            } else {
                                $txn_plan_name = $transaction->arm_plan;
                            }
                            $expand_col_val['plan'] = $txn_plan_name;
                        }                       
                        if ($has_payment_gateway){
                            $content .="<td data-label='".esc_attr($l_pg)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' data-field_data='payment_gateway'>" . $transaction->arm_payment_gateway . "</td>";
                        }else{
                            $expand_col_val['payment_gateway'] = $transaction->arm_payment_gateway;
                        }
                        if ($has_payment_type){
                            $payment_type = $transaction->arm_payment_type;
                            $arm_is_trial = $transaction->arm_is_trial;
                            $content .="<td data-label='".esc_attr($l_pType)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' data-field_data='payment_type'>" . $payment_type . $arm_is_trial . "</td>";
                        }
                        else{
                            $payment_type = $transaction->arm_payment_type;
                            $arm_is_trial = $transaction->arm_is_trial;
                            $expand_col_val['payment_type'] = $payment_type . $arm_is_trial;
                        }
                        if ($has_transaction_status){
                            $arm_transaction_status = $transaction->arm_payment_status;
                            $arm_transaction_status_html = $transaction->arm_payment_status_html;
                            $content .="<td data-label='".esc_attr($l_transStatus)."' id='arm_transaction_list_item_td_" . esc_attr($arm_transaction_status) . "' data-field_data='transaction_status'>" . $arm_transaction_status_html . "</td>";
                        }else{
                            $arm_transaction_status_html = $transaction->arm_payment_status_html;
                            $expand_col_val['transaction_status'] = $arm_transaction_status_html;
                        }
                        if ($has_amount){
                            $content .="<td data-label='".esc_attr($l_amount)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' data-field_data='amount'>";
                            $extraVars = (!empty($r->arm_extra_vars)) ? arm_maybe_unserialize($r->arm_extra_vars) : array();
                            if (!empty($transaction->arm_plan_amount)) {
                                $content .= '<span class="arm_transaction_list_plan_amount">' . $transaction->arm_plan_amount . '</span>';
                            }
                            $content .= '<span class="arm_transaction_list_paid_amount">';
                            if (!empty($transaction->arm_paid_amount)) {
                                $content .= $transaction->arm_paid_amount;
                            }
                            $content .= '</span>';
                            if (!empty($transaction->arm_trial_text) && !empty($extraVars['trial'])) {
                                $trialInterval = $extraVars['trial']['interval'];
                                $content .= '<span class="arm_transaction_list_trial_text">';
                                $content .= $transaction->arm_trial_text;
                                $content .= '</span>';
                            }
                            $content .= "</td>";
                        }
                        else{
                            $arm_plan_amt = '';
                            $extraVars = (!empty($r->arm_extra_vars)) ? arm_maybe_unserialize($r->arm_extra_vars) : array();
                            if (!empty($transaction->arm_plan_amount)) {
                                $arm_plan_amt .= '<span class="arm_transaction_list_plan_amount">' . $transaction->arm_plan_amount . '</span>';
                            }
                            $arm_plan_amt .= '<span class="arm_transaction_list_paid_amount">';
                            if (!empty($transaction->arm_paid_amount)) {
                                $arm_plan_amt .= $transaction->arm_paid_amount;
                            }
                            $arm_plan_amt .= '</span>';
                            if (!empty($transaction->arm_trial_text) && !empty($extraVars['trial'])) {
                                $trialInterval = $extraVars['trial']['interval'];
                                $arm_plan_amt .= '<span class="arm_transaction_list_trial_text">';
                                $arm_plan_amt .= $transaction->arm_trial_text;
                                $arm_plan_amt .= '</span>';
                            }
                            $expand_col_val['amount'] = $arm_plan_amt;
                        }                       
                        if ($has_used_coupon_code){

                            $content .="<td data-label='".esc_attr($l_coupon)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' data-field_data='used_coupon_code'>";
                            if (!empty($transaction->arm_coupon_code)) {
                                $content .= $transaction->arm_coupon_code;
                            } else {
                                $content .= '-';
                            }
                            $content .= "</td>";
                        }
                        else{
                            $expand_col_val['used_coupon_code'] = $transaction->arm_coupon_code;
                        }                       
                        if ($has_used_coupon_discount){
                            $content .="<td data-label='".esc_attr($l_couponDiscount)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id). "' data-field_data='used_coupon_discount'>";
                            if (!empty($transaction->arm_coupon_discount)) {
                                $content .= $transaction->arm_coupon_discount;
                            } else {
                                $content .= '-';
                            }
                            $content .= "</td>";
                        }else{
                            $expand_col_val['used_coupon_discount'] = (!empty($transaction->arm_coupon_discount)) ? $transaction->arm_coupon_discount : '-';
                        }                       
                        if ($has_payment_date){
                            $content .="<td data-label='".esc_attr($l_pDate)."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' data-field_data='payment_date'>" . $transaction->arm_payment_date . "</td>";
                        }
                        else{
                            $expand_col_val['payment_date'] = $transaction->arm_payment_date;
                        }
                        $expand_col_val['tax_percentage'] = '-';
                        $expand_col_val['tax_amount'] = '-';
                        if($enable_tax){
                            if ($has_tax_percentage) {
                                $content .="<td data-label='".esc_attr($l_tPer)."' id='tax_percentage_".esc_attr($transaction->arm_transaction_id)."' data-field_data='tax_percentage'>";
                                if (!empty($transaction->arm_tax_percentage)) {
                                    $content .= $transaction->arm_tax_percentage;
                                }
                                else{
                                    $content .= '-';
                                }
                                $content .="</td>";
                            }else{
                                $expand_col_val['tax_percentage'] = $transaction->arm_tax_percentage;
                            }
                            if ($has_tax_amount) {
                                $content .="<td data-label='".esc_attr($l_tPer)."' id='tax_amount_".esc_attr($transaction->arm_transaction_id)."' data-field_data='tax_amount'>";
                                if (!empty($transaction->arm_tax_amount)) {
                                    $content .= $transaction->arm_tax_amount;
                                }
                                else{
                                    $content .= '-';
                                }
                                $content .= "</td>";
                            }else{
                                $expand_col_val['tax_amount'] = $transaction->arm_tax_amount;
                            }
                        }
                        if ($has_action):
                            if(!empty($args['arm_member_panel'])){
                                $content .="<td data-label='".esc_attr__('Payment Action', 'ARMember')."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "' class='arm_cm_plan_action_btn_container arm_shortcode_action_container'>";
                                
                                $log_type = ($transaction->arm_payment_gateway == 'bank_transfer') ? 'bt_log' : 'other';
                                if($transaction->arm_payment_status == 'success' || $transaction->arm_payment_status == 1){
                                    $view_invoice_content ="<div class='arm_shortcode_grid_action_container'>
                                    <div class='arm_current_membership_action_div arm_shortcode_grid_action_div arm_tooltip' data-tooltip='".$view_invoice_text."'>";
                                    $view_invoice_content .= '<button type="button" class= "arm_view_invoice_button arm_front_invoice_detail" data-log_id="'.esc_attr($transaction->arm_log_id).'" data-log_type="'.esc_attr($log_type).'" ><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M15.4286 10.8889H8.57143M13.1429 6.44444H8.57143M15.4286 15.3333H8.57143M18.8571 2H5.14286C4.83975 2 4.54906 2.11706 4.33474 2.32544C4.12041 2.53381 4 2.81643 4 3.11111V22L6.67429 20.8889L9.33714 22L12 20.8889L14.6629 22L17.3257 20.8889L20 22V3.11111C20 2.81643 19.8796 2.53381 19.6653 2.32544C19.4509 2.11706 19.1602 2 18.8571 2Z" stroke="#617191" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path></svg></button>';
                                        $view_invoice_content .="</div>";
                                    $view_invoice_content .="</div>";
                                }
                                else{
                                    $view_invoice_content = '';
                                }
                                $content .= $view_invoice_content;
                                
                                $content .="</td>";
                            }
                            else{
                                $content .="<td data-label='".esc_attr__('Payment Action', 'ARMember')."' id='arm_transaction_list_item_td_" . esc_attr($transaction->arm_transaction_id) . "'>";
                                $log_type = ($transaction->arm_payment_gateway == 'bank_transfer') ? 'bt_log' : 'other';
                                if($transaction->arm_payment_status == 'success' || $transaction->arm_payment_status == 1){
                                    $view_invoice_content = '<button type="button" class= "arm_view_invoice_button arm_front_invoice_detail" data-log_id="'.esc_attr($transaction->arm_log_id).'" data-log_type="'.esc_attr($log_type).'" >' . $view_invoice_text . '</button>';
                                }
                                else{
                                    $view_invoice_content = '';
                                }
                                $content .= $view_invoice_content;
                                $content .="</td>";
                            }


                        endif;
                        $content .="</tr>";

                        if(!empty($args['arm_member_panel'])){
                            $content .= '<tr class="arm_membership_expand_data" style="display: none;">';
                                $content .= '<td></td>';
                                $content .= '<td colspan="4">';
                                    $content .= '<div class="arm_expand_grid_section">';
                                        foreach($expand_col_lbl as $key => $lbl){
                                            $expand_val = !empty($expand_col_val[$key]) ? $expand_col_val[$key] : '-';				
                                            $content .= '<div class="arm_expand_grid_col">
                                                <div class="arm_expand_grid_col_label">'.$lbl.'</div>
                                                <div class="arm_expand_grid_col_val">'.$expand_val.'</div>
                                            </div>';
                                        }
                                    $content .= '</div>';
                                $content .= '</td>';
                            $content .= '</tr>';
                        }
                    }
                    $content .= "</table>";
                    $nonce = wp_create_nonce('arm_wp_nonce');
                        $content .= "<input type='hidden' name='arm_wp_nonce' value='".esc_attr( $nonce )."'>";
                        $content .='<input type="hidden" name="arm_wp_nonce_check" value="1">';
                        $content .= "</div>";                       
                        $transPaging = '';
                        if($trans_count > $per_page)
                        {
                            $transPaging = $arm_global_settings->arm_get_paging_links($current_page, $trans_count, $per_page, 'transaction');
                        }
                        $content .= "<div class='arm_transaction_paging_container " . esc_attr($is_transaction_class_rtl) . "'>" . $transPaging . "</div>";
                } else {
                    if (is_rtl()) {
                        $is_transaction_class_rtl = 'is_transaction_class_rtl';
                    } else {
                        $is_transaction_class_rtl = '';
                    }
                    $content .= "<div class='arm_transaction_content " . esc_attr($is_transaction_class_rtl) . "' style='overflow-x: auto;' >";
                    $content .= "<table class='arm_user_transaction_list_table arm_front_grid arm_shortcode_grid_table' cellpadding='0' cellspacing='0' border='0' style='border-collapse:unset;'>";
                    $content .= "<thead>";
                    $content .= "<tr class='arm_transaction_list_header arm_shortcode_grid_table_header'>";
                    $has_transaction_id = true;
                    $has_invoice_id = true;
                    $has_plan = true;
                    $has_payment_gateway = true;
                    $has_payment_type = true;
                    $has_transaction_status = true;
                    $has_amount = true;
                    $has_used_coupon_code = true;
                    $has_used_coupon_discount = true;
                    $has_payment_date = true;
                    $has_txn_expand = true;
                    $has_action = true;

                    $all_global_settings = $arm_global_settings->arm_get_all_global_settings();
					$general_settings   = $all_global_settings['general_settings'];
					$all_default_global_setting = $arm_global_settings->arm_default_global_settings();
					$arm_default_front_settings  = $all_default_global_setting['general_settings']['front_settings'];
					$arm_all_member_panel_settings = $arm_global_settings->arm_get_member_panel_settings();
					$arm_member_panel_settings = is_array($arm_all_member_panel_settings) ? $arm_all_member_panel_settings : array();
					$arm_member_panel_settings = isset($arm_all_member_panel_settings['tab_settings']) ? $arm_all_member_panel_settings['tab_settings'] : array();
					
					$arm_appearance_panel_settings = isset($arm_all_member_panel_settings['appearance_settings']) ? $arm_all_member_panel_settings['appearance_settings'] : array();
					$arm_mpt_icons = $arm_global_settings->arm_get_memper_panel_tab_icon_array();
					
					$arm_default_front_settings['color'] = isset($arm_default_front_settings['color']) ? $arm_default_front_settings['color'] : array();
					$arm_appearance_panel_settings['color'] = isset($arm_appearance_panel_settings['color']) ? $arm_appearance_panel_settings['color'] : array();
					
					$frontOptions   = isset($arm_appearance_panel_settings['color']) ? $arm_appearance_panel_settings['color'] : $arm_default_front_settings['color'];

					$arm_primary_color = isset($frontOptions['primary_color'])  ? sanitize_text_field($frontOptions['primary_color'])  : (isset($arm_default_front_settings['color']['primary_color']) ? sanitize_text_field($arm_default_front_settings['color']['primary_color']) : '');

                    if($display_invoice_button == 'true' && $arm_invoice_tax_feature == 1){
                        $has_action = true;
                    }

                    if (in_array('transaction_id', $labels)) {
                        $label_key = array_search('transaction_id', $labels);
                        $l_transID = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Transaction ID', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('transaction_id',$arm_panel_labels))
                        {
                            $has_transaction_id = false;
                            $expand_cols_lbl['transaction_id'] = $l_transID;
                        }
                    } else {
                        $has_transaction_id = false;
                    }
                    if (in_array('invoice_id', $labels)) {
                        $label_key = array_search('invoice_id', $labels);
                        $l_invID = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Invoice ID', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('invoice_id',$arm_panel_labels))
                        {
                            $has_invoice_id = false;
                            $expand_cols_lbl['invoice_id'] = $l_invID;
                        }
                    } else {
                        $has_invoice_id = false;
                    }

                    if (in_array('plan', $labels)) {
                        $label_key = array_search('plan', $labels);
                        $l_plan = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Plan', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('plan',$arm_panel_labels))
                        {
                            $has_plan = false;
                            $expand_cols_lbl['plan'] = $l_plan;
                        }
                    } else {
                        $has_plan = false;
                    }
                    if (in_array('payment_gateway', $labels)) {
                        $label_key = array_search('payment_gateway', $labels);
                        $l_pg = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Payment Gateway', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('payment_gateway',$arm_panel_labels))
                        {
                            $has_payment_gateway = false;
                            $expand_cols_lbl['payment_gateway'] = $l_pg;
                        }
                    } else {
                        $has_payment_gateway = false;
                    }

                    if (in_array('payment_type', $labels)) {
                        $label_key = array_search('payment_type', $labels);
                        $l_pType = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Payment Type', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('payment_type',$arm_panel_labels))
                        {
                            $has_payment_type = false;
                            $expand_cols_lbl['payment_type'] = $l_pType;
                        }
                    } else {
                        $has_payment_type = false;
                    }
                    if (in_array('transaction_status', $labels)) {
                        $label_key = array_search('transaction_status', $labels);
                        $l_transStatus = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Transaction Status', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('transaction_status',$arm_panel_labels))
                        {
                            $has_transaction_status = false;
                            $expand_cols_lbl['transaction_status'] = $l_transStatus;
                        }
                    } else {
                        $has_transaction_status = false;
                    }
                    if (in_array('amount', $labels)) {
                        $label_key = array_search('amount', $labels);
                        $l_amount = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Amount', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('amount',$arm_panel_labels))
                        {
                            $has_amount = false;
                            $expand_col_lbl['amount'] = $l_amount;
                        }
                    } else {
                        $has_amount = false;
                    }
                    if (in_array('used_coupon_code', $labels)) {
                        $label_key = array_search('used_coupon_code', $labels);
                        $l_coupon = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Used Coupon Code', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('used_coupon_code',$arm_panel_labels))
                        {
                            $has_used_coupon_code = false;
                            $expand_cols_lbl['used_coupon_code'] = $l_coupon;
                        }
                    } else {
                        $has_used_coupon_code = false;                       
                    }
                    if (in_array('used_coupon_discount', $labels)) {
                        $label_key = array_search('used_coupon_discount', $labels);
                        $l_couponDiscount = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Used Coupon Discount', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('used_coupon_discount',$arm_panel_labels))
                        {
                            $has_used_coupon_discount = false;
                            $expand_col_lbl['used_coupon_discount'] = $l_couponDiscount;
                        }
                    } else {
                        $has_used_coupon_discount = false;
                    }
                    if (in_array('payment_date', $labels)) {
                        $label_key = array_search('payment_date', $labels);
                        $l_pDate = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Payment Date', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('payment_date',$arm_panel_labels))
                        {
                            $has_payment_date = false;
                            $expand_col_lbl['payment_date'] = $l_pDate;
                        }
                    } else {
                        $has_payment_date = false;                       
                    }
                    if (in_array('tax_percentage', $labels)) {
                        $label_key = array_search('tax_percentage', $labels);
                        $l_tPer = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('TAX Percentage', 'ARMember');
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('tax_percentage',$arm_panel_labels))
                        {
                            $has_tax_percentage = false;
                            $expand_col_lbl['tax_percentage'] = $l_tPer;
                        }
                    } else {
                        $has_tax_percentage = false;
                    }
                    if (in_array('tax_amount', $labels)) {
                        $label_key = array_search('tax_amount', $labels);
                        $l_pAmt = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('TAX Amount', 'ARMember');                       
                        if(!empty($args['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('tax_amount',$arm_panel_labels))
                        {
                            $has_tax_amount = false;
                            $expand_col_lbl['tax_amount'] = $l_pAmt;
                        }
                    } else {
                        $has_tax_amount = false;
                    }
                    if (!empty($args['arm_member_panel']) && !empty($expand_col_lbl)) {
                        $label_key = array_search('arm_member_panel', $labels);
                        $l_pAmt = '';
                    } else {
                        $has_txn_expand = false;
                    }
                    if ($has_txn_expand):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_payment_expand'></th>";
                    endif;
                    if ($has_transaction_id) :
                        $content .= "<th class='arm_transaction_th' id='arm_tm_transid'>{$l_transID}</th>";
                    endif;
                    if ($has_invoice_id) :
                        $content .= "<th class='arm_transaction_th' id='arm_tm_invid'>{$l_invID}</th>";
                    endif;
                    if ($has_plan):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_plan'>{$l_plan}</th>";
                    endif;
                    if ($has_payment_gateway):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_payment_gateway'>{$l_pg}</th>";
                    endif;
                    if ($has_payment_type):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_payment_type'>{$l_pType}</th>";
                    endif;
                    if ($has_transaction_status):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_status'>{$l_transStatus}</th>";
                    endif;
                    if ($has_amount):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_amount'>{$l_amount}</th>";
                    endif;
                    if ($has_used_coupon_code):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_used_coupon_code'>{$l_coupon}</th>";
                    endif;
                    if ($has_used_coupon_discount):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_used_coupon_discount'>{$l_couponDiscount}</th>";
                    endif;
                    if ($has_payment_date):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_payment_date'>{$l_pDate}</th>";
                    endif;

                    if($enable_tax){
                    if ($has_tax_percentage):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_tax_percentage'>{$l_tPer}</th>";
                    endif;
                       
                    if ($has_tax_amount):
                        $content .= "<th class='arm_transaction_th' id='arm_tm_tax_amount'>{$l_pAmt}</th>";
                    endif;
                    }
                    if ($has_action):
                        if (!empty($atts['arm_member_panel'])) {
                            $content .= "";
                        } else {
                            $content .= "<th class='arm_transaction_th' id='arm_tm_payment_action'></th>";
                        }
                    endif;
                    $content .= "</tr>";
                    $content .= "</thead>";
                    $content .="<tr class='arm_transaction_list_item arm_shortcode_grid_list_item'>";
                    $content .="<td colspan='10' class='arm_no_transaction arm_no_plan'><div class='arm_no_result_div'>
                    <svg width='161' height='160' viewBox='0 0 221 220' fill='none' xmlns='http://www.w3.org/2000/svg'><rect class='ap-empty-data-svg-icon-background-color' width='160' height='160' transform='translate(0.5)'></rect><path class='ap-empty-data-svg-icon-color' d='M162.056 82C172.012 82 176.99 82.0004 180.793 83.9424C184.138 85.6506 186.858 88.3758 188.562 91.7285C190.5 95.54 190.5 100.53 190.5 110.509V151.491C190.5 161.47 190.5 166.46 188.562 170.271C186.859 173.624 184.138 176.35 180.793 178.058C176.99 180 172.012 180 162.056 180H58.9443C48.988 180 44.0099 180 40.207 178.058C36.8619 176.35 34.1419 173.624 32.4375 170.271C30.4998 166.46 30.5 161.47 30.5 151.491V110.509C30.5 100.53 30.4998 95.54 32.4375 91.7285C34.1419 88.3759 36.862 85.6506 40.207 83.9424C44.0099 82.0003 48.988 82 58.9443 82H92.5V97.5869C92.5001 108.227 101.348 117 112.172 117C118.478 117 124.407 113.92 128.172 108.88C130.619 105.52 131.843 101.32 131.843 97.2129C131.843 95.2532 130.243 93.6671 128.267 93.667C126.29 93.667 124.69 95.2531 124.689 97.2129C124.689 99.8262 123.843 102.627 122.337 104.773C119.984 108.04 116.125 110 112.172 110C105.301 110 99.6535 104.4 99.6533 97.5869V82H162.056Z' fill='".$arm_primary_color."' fill-opacity='0.2'></path><path class='ap-empty-data-svg-icon-color' d='M78.0537 56C85.3291 56 88.9673 56.0001 92.2383 57.3447C92.761 57.5596 93.2662 57.8048 93.7666 58.0869C92.9453 60.6203 92.5 63.3243 92.5 66.1338V82H58.9443C48.988 82 44.0099 82.0003 40.207 83.9424C36.862 85.6506 34.1419 88.3759 32.4375 91.7285C30.6 95.3428 30.5069 100.017 30.502 109H30.5V82.5C30.5 74.2688 30.4997 70.1529 31.8545 66.9062C33.6611 62.5775 37.1268 59.1378 41.4883 57.3447C44.7595 56 48.9065 56 57.2002 56H78.0537Z' fill='".$arm_primary_color."' fill-opacity='0.3'></path><path class='ap-empty-data-svg-icon-color' d='M162.055 82H144.266C137.678 82 132.69 75.9333 134.007 69.5867L136.831 48.2133C136.925 47.4667 137.584 47 138.149 47C138.525 47 138.807 47.0933 139.09 47.4667L146.243 55.4H159.985L166.95 47.3733C167.232 47.0933 167.608 46.9067 167.891 46.9067C168.456 46.9067 169.114 47.28 169.208 48.0267L172.314 69.7733C173.538 76.12 168.55 82 162.055 82ZM149.161 74.16C146.431 73.5067 142.102 73.5067 139.278 74.16C138.807 74.2533 138.525 74.72 138.619 75.1867C138.713 75.6533 139.09 75.9333 139.56 75.9333C139.655 75.9333 139.749 75.9333 139.749 75.9333C142.196 75.3733 146.243 75.3733 148.69 75.9333C149.161 76.0267 149.725 75.7467 149.82 75.28C149.914 74.8133 149.631 74.2533 149.161 74.16ZM165.632 74.16C162.902 73.5067 158.573 73.5067 155.749 74.16C155.279 74.2533 154.996 74.72 155.09 75.1867C155.184 75.6533 155.561 75.9333 156.032 75.9333C156.126 75.9333 156.22 75.9333 156.22 75.9333C158.667 75.3733 162.714 75.3733 165.161 75.9333C165.632 76.0267 166.197 75.7467 166.291 75.28C166.385 74.8133 166.103 74.2533 165.632 74.16ZM92.5 66.1333V78.5467V82V97.5867C92.5 108.227 101.347 117 112.171 117C118.477 117 124.407 113.92 128.172 108.88C130.619 105.52 131.843 101.32 131.843 97.2133C131.843 95.2533 130.242 93.6667 128.266 93.6667C126.289 93.6667 124.689 95.2533 124.689 97.2133C124.689 99.8267 123.842 102.627 122.336 104.773C119.983 108.04 116.124 110 112.171 110C105.3 110 99.6532 104.4 99.6532 97.5867V82H137.678C136.549 81.3467 135.513 80.4133 134.666 79.3867C132.313 76.4933 131.372 72.8533 132.125 69.2133L134.948 47.84C135.043 47.1867 135.419 46.6267 135.796 46.16C131.184 42.3333 125.254 40 118.76 40C104.265 40 92.5 51.6667 92.5 66.1333Z' fill='".$arm_primary_color."' fill-opacity='0.8'></path><path class='ap-empty-data-svg-icon-color' d='M187.999 31.0315V29.1704L195.057 18.9477V18.8598H188.636V16H199.389V17.9973L192.485 28.0835V28.1717H199.5V31.0315H187.999ZM178.956 36.0161V34.8119L183.523 28.1972V28.1403H179.368V26.2898H186.326V27.5822L181.858 34.1085V34.1657H186.398V36.0161H178.956ZM171.5 40V39.1242L174.822 34.3135V34.2721H171.8V32.9263H176.86V33.8663L173.611 38.6127V38.6542H176.912V40H171.5Z' fill='".$arm_primary_color."' fill-opacity='0.8'></path></svg>".$message_no_record."</div></td>";
                    $content .="</tr>";
                    $content .= "</table>";
                    $content .= "</div>";
                }
                $content .= "</div>";
                $content .= "<div class='armclear'></div>";
                /* Template Arguments Inputs */
                foreach (array('user_id', 'title', 'per_page', 'message_no_record', 'label', 'value','view_invoice_text','view_invoice_css','view_invoice_hover_css','display_invoice_button') as $k) {
                    $content .= '<input type="hidden" class="arm_trans_field_' . esc_attr($k) . '" name="' . esc_attr($k) . '" value="' . esc_attr($args[$k]) . '">';
                }
                $arm_wp_nonce = wp_create_nonce( 'arm_wp_nonce' );
                $content     .= '<input type="hidden" name="arm_wp_nonce" value="' . esc_attr($arm_wp_nonce) . '"/>';
                $content .='<input type="hidden" name="arm_wp_nonce_check" value="1">';
                $content .= '</form>';
                $content .= '<script data-cfasync="false" type="text/javascript">jQuery(document).ready(function ($) { if (typeof arm_transaction_init == "function") { arm_transaction_init(); } });</script>';
                $content .= "</div><div class='arm_invoice_detail_container'></div>";
                $content = apply_filters('arm_after_member_transaction_shortcode_content', $content, $args);
            }
            $content = $this->arm_com_escape_all_shortcodes($content);
            $content = do_shortcode($content);
            $content = $this->arm_com_descaped_all_shortcodes($content);
            return $content;
        }

        function arm_account_detail_shortcode_func($atts, $content, $tag) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            /* ====================/.Begin Set Shortcode Attributes./==================== */
            $atts = shortcode_atts(array(
                'section' => 'profile', /* Values:-> `profile,membership,transactions,close_account,logout` */
                'show_change_subscription' => false,
                'change_subscription_url' => '',
                'fields' => '',
                'social_fields' => '',
                'label' => 'first_name,last_name,user_login,user_email',
                'value' => 'First Name,Last Name,Username,Email',
            ), $atts, $tag);
            $atts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $atts ); //phpcs:ignore
            /* ====================/.End Set Shortcode Attributes./==================== */
            global $wp, $wpdb, $current_user, $current_site, $ARMember, $arm_member_forms, $arm_global_settings, $arm_social_feature, $arm_members_activity;
            $common_messages = $arm_global_settings->arm_get_all_common_message_settings();
            $profileTabTxt = esc_html__('Profile', 'ARMember');
            $membershipTabTxt = esc_html__('Membership', 'ARMember');
            $transactionTabTxt = esc_html__('Transactions', 'ARMember');
            $closeaccountTabTxt = esc_html__('Close Account', 'ARMember');

            $is_user_logged_in = is_user_logged_in();
            if ($is_user_logged_in) {
                $user_id = get_current_user_id();
                $defaultTabSettings = array(
                    'profile' => $profileTabTxt,
                    'membership' => $membershipTabTxt,
                    'transactions' => $transactionTabTxt,
                    'close_account' => $closeaccountTabTxt,
                );
                $atts['section'] = strtolower(str_replace(' ', '', $atts['section']));
                $show_subscription = ($atts['show_change_subscription'] === 'true') ? true : false;
                $sections = (!empty($atts['section'])) ? explode(',', $atts['section']) : array('profile');
                $sections = $ARMember->arm_array_trim($sections);
                $sections = $ARMember->arm_array_unique($sections);
                $displaySections = array();
                if (!empty($sections)) {
                    foreach ($defaultTabSettings as $tab => $title) {
                        if (in_array($tab, $sections)) {
                            $displaySections[] = $tab;
                        }
                    }
                } else {
                    $displaySections[] = 'profile';
                }
                $content = apply_filters('arm_change_account_details_before_display', $content, $atts);
                $frontfontstyle = $arm_global_settings->arm_get_front_font_style();
                $content .=!empty($frontfontstyle['google_font_url']) ? '<link id="google-font" rel="stylesheet" type="text/css" href="' . $frontfontstyle['google_font_url'] . '" />' : ''; //phpcs:ignore

                $content .= '<style type="text/css">';
                $accountWrapperClass = ".arm_account_detail_wrapper";
                $content .= "
					$accountWrapperClass .arm_account_detail_tab_heading{
						{$frontfontstyle['frontOptions']['level_1_font']['font']}
					}
					$accountWrapperClass .arm-form-table-label,
					$accountWrapperClass .arm_account_link_tab a,
					$accountWrapperClass .arm_account_btn_tab a,
					$accountWrapperClass .arm_transaction_list_header th,
					$accountWrapperClass .arm_transactions_container table td:before,
					$accountWrapperClass .arm_form_field_label_text{
						{$frontfontstyle['frontOptions']['level_2_font']['font']}
					}
					$accountWrapperClass .arm-form-table-content,
					$accountWrapperClass .arm_transaction_list_item td,
					$accountWrapperClass .arm_close_account_message,
					$accountWrapperClass .arm_form_input_box{
						{$frontfontstyle['frontOptions']['level_3_font']['font']}
					}
					$accountWrapperClass .arm_details_activity,
					$accountWrapperClass .arm_time_section,
					$accountWrapperClass .arm_paging_wrapper,
					$accountWrapperClass .arm_empty_box_warning,
					$accountWrapperClass .arm_count_txt{
						{$frontfontstyle['frontOptions']['level_4_font']['font']}
					}
					$accountWrapperClass .arm_member_detail_action_links a,
					$accountWrapperClass .arm_activity_display_name a,
					$accountWrapperClass .arm_activity_other_links,	
					$accountWrapperClass .arm_activity_other_links a,
					$accountWrapperClass .arm_member_info_right a{
						{$frontfontstyle['frontOptions']['link_font']['font']}
					}
					$accountWrapperClass .arm_paging_wrapper .arm_paging_links a{
						{$frontfontstyle['frontOptions']['link_font']['font']}
					}
					
				";
                $content .= '</style>';
                if (is_rtl()) {
                    $is_account_detail_class_rtl = 'is_account_detail_class_rtl';
                } else {
                    $is_account_detail_class_rtl = '';
                }
                $content .= '<div class="arm_account_detail_wrapper ' . esc_attr($is_account_detail_class_rtl) . '">';
                if (count($displaySections) == 1) {
                    $content .= "<div class='arm_account_detail_tab_content_wrapper' style='border:1px solid #dee3e9;'>";
                    $content .= '<div class="arm_account_detail_tab arm_account_detail_tab_content arm_account_content_active" data-tab="' . esc_attr($displaySections[0]) . '">';
                    if ($tab == 'membership') {
                        $content .= $this->arm_account_detail_tab_content($displaySections[0], $user_id, $show_subscription);
                    } else {

                        $content .= $this->arm_account_detail_tab_content($displaySections[0], $user_id, false, $atts['fields'], $atts['social_fields'], array(), array(), $atts);
                    }
                    $content .= '</div>';
                    $content .= '</div>';
                } else {
                    $tabLinks = $tabContent = $tabContentActiveClass = '';
                    $i = 0;
                    foreach ($displaySections as $tab) {
                        $tabLinkClass = 'arm_account_link_tab';
                        $tabBtnClass = 'arm_account_btn_tab';
                        $tabContentActiveClass = 'arm_account_content_right';
                        if ($i == 0) {
                            $tabLinkClass .= ($i == 0) ? ' arm_account_link_tab_active' : '';
                            $tabBtnClass .= ($i == 0) ? ' arm_account_btn_tab_active' : '';
                            $tabContentActiveClass = 'arm_account_content_active';
                        }
                        $tabLinks .= '<li class="' . esc_attr($tabLinkClass) . '" data-tab="' . esc_attr($tab) . '">';
                        $tabLinks .= '<a href="javascript:void(0)">' . $defaultTabSettings[$tab] . '</a>';
                        $tabLinks .= '</li>';
                        $tabContent .= '<div class="' . esc_attr($tabBtnClass) . '" data-tab="' . esc_attr($tab) . '"><a href="javascript:void(0)">' . $defaultTabSettings[$tab] . '</a></div>';
                        $tabContent .= '<div class="arm_account_detail_tab arm_account_detail_tab_content ' . esc_attr($tabContentActiveClass) . '" data-tab="' . esc_attr($tab) . '">';
                        if ($tab == 'membership') {
                            $tabContent .= $this->arm_account_detail_tab_content($tab, $user_id, $show_subscription);
                        } else {
                            $tabContent .= $this->arm_account_detail_tab_content($tab, $user_id);
                        }
                        $tabContent .= '</div>';
                        $i++;
                    }
                    $tabLinks .= '<li class="arm_account_slider"></li>';
                    $content .= '<div class="arm_account_tabs_wrapper">';
                    $content .= '<div class="arm_account_detail_tab_links"><ul>' . $tabLinks . '</ul></div>';
                    $content .= '<div class="arm_account_detail_tab_content_wrapper">' . $tabContent . '</div>';
                    $content .= '</div>';
                }
                $content .= '</div>';
                $content = apply_filters('arm_change_account_details_after_display', $content, $atts);
            } else {
                $default_login_form_id = $arm_member_forms->arm_get_default_form_id('login');

                $arm_all_global_settings = $arm_global_settings->arm_get_all_global_settings();

                $page_settings = $arm_all_global_settings['page_settings'];
                $general_settings = $arm_all_global_settings['general_settings'];

                $login_page_id = (isset($page_settings['login_page_id']) && $page_settings['login_page_id'] != '' && $page_settings['login_page_id'] != 404 ) ? $page_settings['login_page_id'] : 0;
                if ($login_page_id == 0) {
                    if ($general_settings['hide_wp_login'] == 1) {
                        $login_page_url = ARM_HOME_URL;
                    } else {
                        $referral_url = wp_get_current_page_url();
                        $referral_url = (!empty($referral_url) && $referral_url != '') ? $referral_url : wp_get_current_page_url();
                        $login_page_url = wp_login_url($referral_url);
                    }
                } else {
                    $login_page_url = get_permalink($login_page_id) . '?arm_redirect=' . urlencode(wp_get_current_page_url());
                }
                $login_page_url = apply_filters('arm_modify_redirection_page_external', $login_page_url,0,$login_page_id);
                if (preg_match_all('/arm_redirect/', $login_page_url, $match) < 2) {
                    wp_redirect($login_page_url);
                }
            }
            return $content;
        }

        function arm_account_detail_tab_content($tab, $user_id = 0, $show_subscription = false, $fields = '', $social_fields = '', $renew_subscription_options = array(), $cancel_subscription_options = array(), $atts = array()) {
            global $wp, $wpdb, $current_user, $current_site, $ARMember, $arm_member_forms, $arm_global_settings;
            if (empty($renew_subscription_options)) {
                $renew_subscription_options['display_renew_btn'] = "true";
                $renew_subscription_options['renew_text'] = esc_html__('Renew', 'ARMember');
                $renew_subscription_options['renew_url'] = '';
                $renew_subscription_options['renew_css'] = '';
                $renew_subscription_options['renew_hover_css'] = '';
            }

            if (empty($cancel_subscription_options)) {
                $cancel_subscription_options['display_cancel_btn'] = "true";
                $cancel_subscription_options['cancel_text'] = esc_html__('Cancel', 'ARMember');

                $cancel_subscription_options['cancel_css'] = '';
                $cancel_subscription_options['cancel_hover_css'] = '';
            }

            $content = $tabTitle = $tabTitleLinks = $tabContent = '';
            $global_settings = $arm_global_settings->global_settings;
            switch ($tab) {
                case 'profile':
                    $tabTitle = ( isset($atts['title']) && !empty($atts['title'])) ? $atts['title'] : esc_html__('Profile Detail', 'ARMember');
                    $tabContent = do_shortcode("[arm_view_profile fields='{$fields}' label='{$atts["label"]}' value='{$atts["value"]}' social_fields='{$social_fields}']");
                    if (isset($global_settings['edit_profile_page_id']) && $global_settings['edit_profile_page_id'] != 0) {
                        $editProfilePage = $arm_global_settings->arm_get_permalink('', $global_settings['edit_profile_page_id']);
                        $editProfilePage = apply_filters('arm_modify_redirection_page_external', $editProfilePage,0,$global_settings['edit_profile_page_id']);
                        $tabTitleLinks .= '<a href="' . esc_url($editProfilePage) . '" class="arm_front_edit_member_link">' . esc_html__("Edit Profile", 'ARMember') . '</a>';
                    }
                    /* $tabTitleLinks .= do_shortcode('[arm_logout label="Logout" type="link" user_info="false" redirect_to="' . ARM_HOME_URL . '"]'); */
                    break;
                case 'membership':
                    $tabTitle = ( isset($atts['title']) && !empty($atts['title'])) ? $atts['title'] : esc_html__('Current Membership', 'ARMember');
                    $label = "label=''";
                    $value = "value=''";


                    if (isset($atts) && !empty($atts)) {
                        $label = "label='" . $atts['membership_label'] . "'";
                        $value = "value='" . $atts['membership_value'] . "'";
                    }

                    $display_renew_btn = "display_renew_button='" . $renew_subscription_options['display_renew_btn'] . "'";
                    $renew_text = "renew_text='" . $renew_subscription_options['renew_text'] . "'";
                    $renew_url = "renew_url='" . $renew_subscription_options['renew_url'] . "'";
                    $renew_css = "renew_css='" . $renew_subscription_options['renew_css'] . "'";
                    $renew_hover_css = "renew_hover_css='" . $renew_subscription_options['renew_hover_css'] . "'";


                    $display_cancel_btn = "display_cancel_button='" . $cancel_subscription_options['display_cancel_btn'] . "'";
                    $cancel_text = "cancel_text='" . $cancel_subscription_options['cancel_text'] . "'";

                    $cancel_css = "cancel_css='" . $cancel_subscription_options['cancel_css'] . "'";
                    $cancel_hover_css = "cancel_hover_css='" . $cancel_subscription_options['cancel_hover_css'] . "'";

                    $shortcode = '[arm_subscription_detail ' . $label . ' ' . $value . ' ' . $display_renew_btn . ' ' . $renew_text . ' ' . $renew_url . ' ' . $renew_css . ' ' . $renew_hover_css . ' ' . $display_cancel_btn . ' ' . $cancel_text . ' ' . $cancel_css . ' ' . $cancel_hover_css . ']';
                    $tabContent = do_shortcode($shortcode);


                    if ($show_subscription) {
                        $tabTitleLinks = '<a href="' . esc_url($change_subscription_url) . '" class="arm_front_edit_subscriptions_link">' . esc_html__("Change Subscription", 'ARMember') . '</a>';
                    }

                    break;
                case 'transactions':
                    $tabTitle = esc_html__('Transaction History', 'ARMember');
                    $noRecordText = esc_html__('No transactions found.', 'ARMember');
                    $tabContent = do_shortcode('[arm_member_transaction user_id="' . $user_id . '" title="" message_no_record="' . $noRecordText . '"]');
                    break;
                case 'close_account':
                    $tabTitle = esc_html__('Close Account', 'ARMember');
                    $tabContent = do_shortcode('[arm_close_account]');
                    break;
                case 'logout':
                    $tabContent = do_shortcode('[arm_logout label="Logout" type="link" user_info="false" redirect_to="' . ARM_HOME_URL . '"]');
                    break;
                default:
                    break;
            }
            if (!empty($tabTitle)) {
                $content .= '<div class="arm_account_detail_tab_heading">' . $tabTitle . '</div>';
            }
            if (!empty($tabTitleLinks)) {
                $content .= '<div class="arm_account_detail_tab_link_belt arm_member_detail_action_links">' . $tabTitleLinks . '</div>';
            }
            $content .= '<div class="arm_account_detail_tab_body arm_account_detail_tab_' . esc_attr($tab) . '">' . $tabContent . '</div>';

            return $content;
        }

        function arm_view_profile_shortcode_func($atts, $content, $tag) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            global $arm_global_settings;
            /* ====================/.Begin Set Shortcode Attributes./==================== */
            $atts = shortcode_atts(array(
                'title' => '',
                'label' => 'first_name,last_name,user_login,user_email',
                'fields' => '',
                'value' => 'First Name,Last Name,Username,Email',
                'social_fields' => '',
            ), $atts, $tag);
            $atts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $atts ); //phpcs:ignore

            /* ====================/.End Set Shortcode Attributes./==================== */

            if(!empty($atts['fields'])){

            $display_fields = explode(',', rtrim($atts['fields'], ','));
            $display_fields_value = array();
            }
            else{
            $display_fields = explode(',', rtrim($atts['label'], ','));
            $display_fields_value = explode(',', rtrim($atts['value'], ','));
            }
            $date_time_format = $arm_global_settings->arm_get_wp_date_format();

            $social_fields = explode(',', rtrim($atts['social_fields'], ','));
            global $wp, $wpdb, $wp_roles, $current_user, $current_site, $arm_errors, $ARMember, $arm_members_class, $arm_member_forms, $arm_global_settings, $arm_subscription_plans, $arm_social_feature, $arm_pay_per_post_feature,$arm_members_directory;
            if (is_user_logged_in()) {
                $dbFormFields = $arm_member_forms->arm_get_db_form_fields(true);
                $user_id = get_current_user_id();
                $user = get_user_by('id', $user_id);
                $user_metas = arm_get_user_meta($user_id);
                $role_names = $wp_roles->get_names();
                $content = '';
                $content .= '<div class="arm_view_profile_wrapper arm_account_detail_block">';
                $content .= '<table class="form-table">';

                if (!empty($display_fields) && !empty($dbFormFields)) {

                    foreach ($dbFormFields as $fieldMeta_key => $fieldOpt) {
                        if (in_array($fieldMeta_key, $display_fields)) {

                            $key = array_search($fieldMeta_key, $display_fields);

                            $fieldMeta_value = (isset($user->$fieldMeta_key) ? $user->$fieldMeta_key : '');
                            //$pattern = '/^(date\_(.*))/';

                            /*
                            if(preg_match($pattern, $fieldMeta_key)){
                                $fieldMeta_value  =  date_i18n($date_time_format, strtotime($fieldMeta_value));
                            }
                            */

                            if (is_array($fieldMeta_value)) {
                                $fieldMeta_value = $ARMember->arm_array_trim($fieldMeta_value);
                                $fieldMeta_value = implode(', ', $fieldMeta_value);
                            }
                            $content .= '<tr class="form-field">';
                            $field_label = (isset($display_fields_value[$key]) && !empty($display_fields_value[$key])) ? wp_unslash($display_fields_value[$key]) : wp_unslash($fieldOpt['label']);
                            $content .= '<th class="arm-form-table-label">' . $field_label  . ' :</th>';

                            if ($fieldOpt['type'] == 'file' || $fieldOpt['type'] == 'avatar' || $fieldOpt['type'] == 'profile_cover') {
                                if ($fieldMeta_value != '') {
                                    $files = explode(',',$fieldMeta_value);
                                    $file_data = '';
                                    if(is_array($files) && !empty($files) && count($files) > 1)
                                    {
                                        foreach($files as $file)
                                        {
                                            $exp_val = explode("/", $file);
                                            $filename = $exp_val[count($exp_val) - 1];
                                            $file_extension = explode('.', $filename);
                                            $file_ext = $file_extension[count($file_extension) - 1];
                                            if (in_array($file_ext, array('jpg', 'jpeg', 'jpe', 'png', 'bmp', 'tif', 'tiff', 'JPG', 'JPEG', 'JPE', 'PNG', 'BMP', 'TIF', 'TIFF'))) {
                                                $fileUrl = $file;
                                            } else {
                                                $fileUrl = MEMBERSHIPLITE_IMAGES_URL . '/file_icon.svg';
                                            }
                                            $file_data .= '<a target="__blank" href="' . esc_url($file) . '"><img style="max-width: 100px;height: auto;padding:10px" src="' . $fileUrl . '"></a>';
                                        }
                                    }
                                    else
                                    {
                                        $exp_val = explode("/", $fieldMeta_value);
                                        $filename = $exp_val[count($exp_val) - 1];
                                        $file_extension = explode('.', $filename);
                                        $file_ext = $file_extension[count($file_extension) - 1];
                                        if (in_array($file_ext, array('jpg', 'jpeg', 'jpe', 'png', 'bmp', 'tif', 'tiff', 'JPG', 'JPEG', 'JPE', 'PNG', 'BMP', 'TIF', 'TIFF'))) {
                                            $fileUrl = $fieldMeta_value;
                                        } else {
                                            $fileUrl = MEMBERSHIPLITE_IMAGES_URL . '/file_icon.svg';
                                        }
                                        $file_data = '<a target="__blank" href="' . esc_url($fieldMeta_value) . '"><img style="max-width: 100px;height: auto;" src="' . $fileUrl . '"></a>';
                                    }
                                } else {
                                    $file_data = '';
                                }
                                if ($file_data != '') {
                                    $content .= '<td class="arm-form-table-content">'.$file_data.'</td>';
                                } else {
                                    $content .= '<td class="arm-form-table-content">' . esc_html($fieldMeta_value) . '</td>';
                                }
                            } else if($fieldOpt['type'] == 'url') {
                                $content .= '<td class="arm-form-table-content"><a href="'.esc_url($fieldMeta_value).'" target="_blank">' . $fieldMeta_value . '</a></td>';
                            } else if($fieldOpt['type'] == 'select' || $fieldOpt['type'] == 'radio') {
                                if(!empty($fieldMeta_value))
                                {
                                    $arm_tmp_select_val = !empty($fieldOpt['options']) ? $fieldOpt['options'] : '';
                                    foreach($arm_tmp_select_val as $arm_tmp_select_key => $arm_tmp_val)
                                    {
                                        $arm_tmp_select_val_arr = explode(':', $arm_tmp_val);
                                        $arm_tmp_selected_option_val = end($arm_tmp_select_val_arr);
                                        if($arm_tmp_selected_option_val == $fieldMeta_value)
                                        {
                                            $fieldMeta_value = str_replace(':'.$arm_tmp_selected_option_val, '', $arm_tmp_val);
                                            break;
                                        }
                                    }
                                }
                                $content .= "<td class='arm-form-table-content'>".$fieldMeta_value."</td>";
                            }else if($fieldOpt['type'] == 'checkbox'){
                                $arm_tmp_checkbox_val = !empty($fieldOpt['options']) ? $fieldOpt['options'] : array();
                                
                                if (!is_array($fieldMeta_value) && !empty($fieldMeta_value)) {
                                    $fieldMeta_value = explode(',', $fieldMeta_value);
                                }

                                if(is_array($fieldMeta_value)){
                                    if(!empty(array_filter($fieldMeta_value, 'strlen')))
                                    {
                                        foreach($fieldMeta_value as $arm_tmp_chk_return_key => $arm_tmp_chk_return_val)
                                        {
                                            $arm_tmp_chk_return_val = trim($arm_tmp_chk_return_val);
                                            if($arm_tmp_chk_return_val === '')
                                            {
                                                continue;
                                            }
                                
                                            foreach($arm_tmp_checkbox_val as $arm_tmp_select_key => $arm_tmp_val)
                                            {
                                                $arm_tmp_checkbox_val_arr = explode(':', $arm_tmp_val);
                                                $arm_tmp_selected_option_val = end($arm_tmp_checkbox_val_arr);
                                
                                                if($arm_tmp_selected_option_val == $arm_tmp_chk_return_val)
                                                {
                                                    $fieldMeta_value[$arm_tmp_chk_return_key] = reset($arm_tmp_checkbox_val_arr);
                                                    break;
                                                }
                                            }
                                        }
                                        $fieldMeta_value = implode(', ', $fieldMeta_value);
                                    }
                                    
                                }
                                
                                $content .= '<td class="arm-form-table-content">' . $fieldMeta_value . '</td>';
                                
                            } else {
                                $content .= '<td class="arm-form-table-content">' . esc_html($fieldMeta_value) . '</td>';
                            }
                            $content .= '</tr>';
                        }
                    }
                    foreach ($display_fields as $key => $fieldMeta_key) {
                        $defaultPlanData = $arm_subscription_plans->arm_default_plan_array();
                        $date_format = $arm_global_settings->arm_get_wp_date_format();
                        if($fieldMeta_key=='arm_membership_plan' || $fieldMeta_key=='arm_membership_plan_expiry_date' || $fieldMeta_key == 'arm_membership_plan_renew_date')
                        {
                            
                            
                            $arm_user_plan_ids = arm_get_user_meta($user_id,'arm_user_plan_ids',true);
                            $arm_user_plan_ids = !empty($arm_user_plan_ids) ? $arm_user_plan_ids : array();
                            if(is_array($arm_user_plan_ids))
                            {
                                if($arm_pay_per_post_feature->isPayPerPostFeature)
                                {
                                    $arm_user_post_ids = arm_get_user_meta($user_id, 'arm_user_post_ids', true);
                                    foreach($arm_user_plan_ids as $arm_plan_key => $arm_plan_val)
                                    {
                                        if(isset($arm_user_post_ids[$arm_plan_val]) && in_array($arm_user_post_ids[$arm_plan_val], $arm_user_post_ids))
                                        {
                                            unset($arm_user_plan_ids[$arm_plan_key]);
                                        }
                                    }
                                }
                                            
                                $arm_membership_plan_name = '';
                                $arm_expire_plan = '';
                                $next_recurring_date = '';
                                foreach ($arm_user_plan_ids as $arm_user_plan_id) {
                                    $planData = arm_get_user_meta($user_id, 'arm_user_plan_' . $arm_user_plan_id, true);
                                    $userPlanDatameta = !empty($planData) ? $planData : array();
                                    $planData = shortcode_atts($defaultPlanData, $userPlanDatameta);
                                    $plan_detail = $planData['arm_current_plan_detail'];
                                    if(isset($plan_detail['arm_subscription_plan_name'])){
                                        $plan_detail['arm_subscription_plan_name'] = apply_filters('arm_modify_membership_plan_name_external',$plan_detail['arm_subscription_plan_name'],$arm_user_plan_id);
                                    }
                                    if(empty($arm_membership_plan_name))
                                    {
                                        if (isset($plan_detail['arm_subscription_plan_name'])) {
                                            $arm_membership_plan_name = $plan_detail['arm_subscription_plan_name'];
                                        }
                                    }
                                    else
                                    {
                                        $arm_membership_plan_name .= ',<br>'.$plan_detail['arm_subscription_plan_name'];
                                    }
                                    if(empty($arm_expire_plan))
                                    {
                                        $arm_expire_plan = !empty($planData['arm_expire_plan']) ? date_i18n($date_format,$planData['arm_expire_plan']) : esc_html__("Never", "ARMember");
                                    }
                                    else
                                    {
                                        $arm_expire_plan .= ',<br>';
                                        $arm_expire_plan .= !empty($planData['arm_expire_plan']) ? date_i18n($date_format,$planData['arm_expire_plan']) : esc_html__("Never", "ARMember");
                                    }
                                    if(empty($next_recurring_date))
                                    {
                                        $next_recurring_date = !empty($planData['arm_next_due_payment']) ? date_i18n($date_format,$planData['arm_next_due_payment']) : esc_html__("Never", "ARMember");
                                    }
                                    else
                                    {
                                        $next_recurring_date .= ',<br>';
                                        $next_recurring_date .= !empty($planData['arm_next_due_payment']) ? date_i18n($date_format,$planData['arm_next_due_payment']) : esc_html__("Never", "ARMember");
                                    }
                                }
                            }
                            if($fieldMeta_key=='arm_membership_plan')
                            {
                                $content .= '<tr class="form-field">';
                                $field_label = (isset($display_fields_value[$key]) && !empty($display_fields_value[$key])) ? $display_fields_value[$key] : '';
                                $content .= '<th class="arm-form-table-label">' . $field_label  . ' :</th>';
                                $fieldMeta_value = !empty($arm_membership_plan_name) ? $arm_membership_plan_name : '-';
                                $content.='<td class="arm-form-table-content">' . $fieldMeta_value . '</td>';
                                $content .= '</tr>';
                            }
                            if($fieldMeta_key=='arm_membership_plan_expiry_date')
                            {
                                $content .= '<tr class="form-field">';
                                $field_label = (isset($display_fields_value[$key]) && !empty($display_fields_value[$key])) ? $display_fields_value[$key] : '';
                                $content .= '<th class="arm-form-table-label">' . $field_label  . ' :</th>';
                                $fieldMeta_value = !empty($arm_expire_plan) ? $arm_expire_plan : '-';
                                $content.='<td class="arm-form-table-content">' . $fieldMeta_value . '</td>';
                                $content .= '</tr>';
                            }
                            if($fieldMeta_key=='arm_membership_plan_renew_date')
                            {
                                $content .= '<tr class="form-field">';
                                $field_label = (isset($display_fields_value[$key]) && !empty($display_fields_value[$key])) ? $display_fields_value[$key] : '';
                                $content .= '<th class="arm-form-table-label">' . $field_label  . ' :</th>';
                                $fieldMeta_value = !empty($next_recurring_date) ? $next_recurring_date : '-';
                                $content.='<td class="arm-form-table-content">' . $fieldMeta_value . '</td>';
                                $content .= '</tr>';
                            }
                        }
                    }

                }
                $socialProfileFields = $arm_member_forms->arm_social_profile_field_types();
                if (!empty($social_fields) && !empty($socialProfileFields) && $arm_social_feature->isSocialFeature) {
                    foreach ($social_fields as $sfield) {
                        if (isset($socialProfileFields[$sfield])) {
                            $spfMetaKey = 'arm_social_field_' . $sfield;
                            $sfValue = arm_get_user_meta($user_id, $spfMetaKey, true);
                            $content .= '<tr class="form-field">';
                            $content .= '<th class="arm-form-table-label">' . $socialProfileFields[$sfield] . ' :</th>';
                            $content .= '<td class="arm-form-table-content"><a href="'.esc_url($sfValue).'" target="_blank">' . $sfValue . '</a></td>';
                            $content .= '</tr>';
                        }
                    }
                }
                $content .= '</table>';
                $content .= '</div>';
            } else {
                $default_login_form_id = $arm_member_forms->arm_get_default_form_id('login');
                return do_shortcode("[arm_form id='$default_login_form_id' is_referer='1']");
            }
            return $content;
        }

        function arm_close_account_shortcode_func($atts, $content, $tag) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            /* ====================/.Begin Set Shortcode Attributes./==================== */
            $atts = shortcode_atts(array(
                'title' => '',
                'set_id' => '',
                'css' => '',
            ), $atts, $tag);
            $atts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $atts ); //phpcs:ignore

            
            /* ====================/.End Set Shortcode Attributes./==================== */
            global $wp, $wpdb, $wp_roles, $current_user, $arm_errors, $ARMember, $arm_members_class, $arm_member_forms, $arm_global_settings;

            $common_messages = $arm_global_settings->arm_get_all_common_message_settings();
            $caFormTitle = isset($common_messages['arm_form_title_close_account']) ? $common_messages['arm_form_title_close_account'] : '';
            $caFormDesc = isset($common_messages['arm_form_description_close_account']) ? $common_messages['arm_form_description_close_account'] : '';
            $passwordFieldLabel = isset($common_messages['arm_password_label_close_account']) ? $common_messages['arm_password_label_close_account'] : esc_html__('Your Password', 'ARMember');
            $submitBtnTxt = isset($common_messages['arm_submit_btn_close_account']) ? $common_messages['arm_submit_btn_close_account'] : esc_html__('Submit', 'ARMember');
            $caBlankPassMsg = isset($common_messages['arm_blank_password_close_account']) ? $common_messages['arm_blank_password_close_account'] : esc_html__('Password cannot be left Blank.', 'ARMember');
            if (is_user_logged_in()) {
                do_action('arm_before_render_close_account_form', $atts);
                $user_id = get_current_user_id();
                $formRandomID = arm_generate_random_code();
                $content = apply_filters('arm_before_close_account_shortcode_content', $content, $atts);
                $validation_pos = 'bottom';
                $field_position = 'left';
                $form_style = array(
                    'form_title_position' => 'left'
                );
                if (!isset($atts['set_id']) || $atts['set_id'] == '') {
                    $setform_settings = $wpdb->get_row( $wpdb->prepare("SELECT `arm_form_id`, `arm_form_type`, `arm_form_settings`, `arm_set_name` FROM `" . $ARMember->tbl_arm_forms . "` WHERE `arm_form_type`=%s AND `arm_is_default`=%d ORDER BY arm_form_id DESC LIMIT 1",'login',1 ));//phpcs:ignore --Reason $ARMember->tbl_arm_forms is a table name
                } else {
                    $setform_settings = $wpdb->get_row( $wpdb->prepare("SELECT `arm_form_id`, `arm_form_type`, `arm_form_settings`, `arm_set_name` FROM `" . $ARMember->tbl_arm_forms . "` WHERE `arm_form_id` = %d AND `arm_form_type`=%s ORDER BY arm_form_id DESC LIMIT 1",intval( $atts['set_id'] ),'login') ); //phpcs:ignore --Reason $ARMember->tbl_arm_forms is a table name
                    if (empty($setform_settings)) {
                        $setform_settings = $wpdb->get_row( $wpdb->prepare("SELECT `arm_form_id`, `arm_form_type`, `arm_form_settings`, `arm_set_name` FROM `" . $ARMember->tbl_arm_forms . "` WHERE `arm_form_type`=%s AND `arm_is_default`='1' ORDER BY arm_form_id DESC LIMIT 1" ,'login'));//phpcs:ignore --Reason $ARMember->tbl_arm_forms is a table name
                    }
                }
                $formRandomID = $setform_settings->arm_form_id.'_'.$formRandomID; 
                $set_style_option = arm_maybe_unserialize($setform_settings->arm_form_settings);
                $form_style = $set_style_option['style'];
                $form_style_class = ' arm_form_close_account';
                $form_style_class .= ' arm_form_layout_' . $form_style['form_layout'];

                if($form_style['form_layout']=='writer')
                {
                    $form_style_class .= ' arm-default-form arm-material-style ';
                }
                else if($form_style['form_layout']=='rounded')
                {
                    $form_style_class .= ' arm-default-form arm-rounded-style ';
                }
                else if($form_style['form_layout']=='writer_border')
                {
                    $form_style_class .= ' arm-default-form arm--material-outline-style ';
                }
                else {
                    $form_style_class .= ' arm-default-form ';
                }

                $form_style_class .= ($form_style['label_hide'] == '1') ? ' armf_label_placeholder' : '';
                $form_style_class .= ' armf_alignment_' . $form_style['label_align'];
                $form_style_class .= ' armf_layout_' . $form_style['label_position'];
                $form_style_class .= ' armf_button_position_' . $form_style['button_position'];
                $form_style_class .= ($form_style['rtl'] == '1') ? ' arm_form_rtl' : ' arm_form_ltr';
                if (is_rtl()) {
                    $form_style_class .= ' arm_form_rtl';
                    $form_style_class .= ' arm_rtl_site';
                } else {
                    $form_style_class .= ' arm_form_ltr';
                }
                $validation_pos = !empty($form_style['validation_position']) ? $form_style['validation_position'] : 'bottom';
                $field_position = !empty($form_style['field_position']) ? $form_style['field_position'] : 'left';
                $content .= $this->arm_close_account_form_style($setform_settings->arm_form_id, $formRandomID);
                if (isset($atts['css']) && $atts['css'] != '') {
                    $content .= '<style>' . $this->arm_br2nl($atts['css']) . '</style>';
                }
		
                $form_attr = '';
                $form_attr .= ' data-random-id="' . esc_attr($formRandomID) . '" ';
                $general_settings = isset($arm_global_settings->global_settings) ? $arm_global_settings->global_settings : array();
                $spam_protection = isset($general_settings['spam_protection']) ? $general_settings['spam_protection'] : '';
                
                $ARMember->arm_session_start();

                $captcha_code = arm_generate_captcha_code();

                if (!empty($spam_protection))
                {
                    $_SESSION['ARM_VALIDATE_SCRIPT'] = true;
                    $form_attr .= ' data-submission-key="' . esc_attr($captcha_code) . '" ';
                }
                if(!empty($form_style['validation_type']) && $form_style['validation_type'] == 'standard') {
                    $form_style_class .= " arm_standard_validation_type ";
                    $validation_pos = "bottom";
                }
                $content .= '<div class="arm_close_account_container arm_account_detail_block">';
                $content .= '<div class="arm_close_account_form_container arm-form-container">';

                $content .= '<div class="arm_form_message_container">';
                $content .= '<div class="arm_error_msg arm-df__fc--validation__wrap" id="arm_message_text" style="display:none;"></div>';
                $content .= '<div class="arm_success_msg" id="arm_message_text" style="display:none;"></div>';
                $content .= '</div>';
                $content .= '<form method="post" name="arm_form_ca" id="arm_form' . esc_attr($formRandomID) . '" class="arm_form arm_materialize_form ' . esc_attr($form_style_class) . '" enctype="multipart/form-data" novalidate '.$form_attr.'>';
                $content .= '<div class="arm-df-wrapper arm_msg_pos_' . esc_attr($validation_pos) . '">';
                $content .= '<div class="arm-df__fields-wrapper arm-df__fields-wrapper_close_account arm_field_position_' . esc_attr($field_position) . ' arm_front_side_form">';
                if (!empty($caFormTitle)) {
                    $form_title_position = (!empty($form_style['form_title_position'])) ? $form_style['form_title_position'] : 'left';
                    $content .= '<div class="arm-df__heading armalign' . esc_attr($form_title_position) . '">';
                    $content .= '<span class="arm-df__heading-text">' . $caFormTitle . '</span>';
                    $content .= '</div>';
                }
                if (!empty($caFormDesc)) {
                    $content .= '<div class="arm_close_account_message">' . $caFormDesc . '</div>';
                }
                $content .= '<div class="armclear"></div>';
                $content .= '<div class="arm-control-group arm-df__form-group arm-df__form-group_password" id="arm-df__form-group_password_ca">';
                $content .= '<div class="arm_form_label_wrapper arm-df__field-label arm_form_member_field_password">';
                //$content .= '<div class="arm_member_form_field_label">';
                $content .= '<div class="arm-df__label-asterisk">*</div>';
                $content .= '<label class="arm_form_field_label_text">' . $passwordFieldLabel . '</label>';
                //$content .= '</div>';
                $content .= '</div>';
                //$content .= '<div class="arm_label_input_separator"></div>';
                $content .= '<div class="arm-df__form-field">';
                $content .= '<div class="arm-df__form-field-wrap_password arm-controls arm-df__form-field-wrap">';
                //$content .= '<label class="arm-df__label-text" for="arm_close_account_pass_' . $formRandomID . '">' . $passwordFieldLabel . '</label>';
                $content .= '<input name="pass" id="arm_close_account_pass_' . esc_attr($formRandomID) . '" type="password" autocomplete="off" value="" class="arm-df__form-control" required="required" data-validation-required-message="'.(esc_html__("Password cannot be left blank", 'ARMember')).'" data-msg-invalid="'.(esc_html__("Please enter valid data", "ARMember")).'">';
                if($form_style['form_layout']=='writer_border')
                {
                    $content .= '<div class="arm-notched-outline">';
                    $content .= '<div class="arm-notched-outline__leading"></div>';
                    $content .= '<div class="arm-notched-outline__notch">';
                }
                $content .= '<label class="arm-df__label-text" for="arm_close_account_pass_' . esc_attr($formRandomID) . '">' . $passwordFieldLabel . '</label>';
                if($form_style['form_layout']=='writer_border')
                {
                    $content .= '</div>';
                    $content .= '<div class="arm-notched-outline__trailing"></div>';
                    $content .= '</div>';
                }
                $content .= '<button type="button" class="arm-df__fc-icon --arm-suffix-icon arm_visible_password_material"><i class="armfa armfa-eye"></i></button>';
                //$content .= '<div class="arm-df__fc--validation">';
                //$content .= '<div data-ng-message="required" class="arm_error_msg arm-df__fc--validation__wrap"><div class="arm_error_box_arrow"></div>' . $caBlankPassMsg . '</div>';
                //$content .= '<div data-ng-message="invalid" class="arm_error_msg arm-df__fc--validation__wrap"><div class="arm_error_box_arrow"></div>' . esc_html__('Please enter valid password', 'ARMember') . '</div>';
                //$content .= '</div>';
                $content .= '</div>';
                $content .= '</div>';
                $content .= '</div>';
                /* ---------------------------------------------------------- */
                $content .= '<div class="arm-df__form-group arm-df__form-group_submit arm_admin_form_field_container">';
                //$content .= '<div class="arm_form_label_wrapper arm-df__field-label arm_form_member_field_submit"></div>';

                if(file_exists(ABSPATH . 'wp-admin/includes/file.php')){
                    require_once(ABSPATH . 'wp-admin/includes/file.php');
                }

                WP_Filesystem();
                global $wp_filesystem;
                $arm_loader_url = MEMBERSHIPLITE_IMAGES_DIR . "/loader.svg";
                $arm_loader_img = $wp_filesystem->get_contents($arm_loader_url);

                $content .= '<div class="arm-df__form-field">';
                $content .= '<div class="arm-df__form-field-wrap_submit arm-df__form-field-wrap">';
                $btnAttr = (current_user_can('administrator')) ? 'disabled="disabled"' : '';
                $content .= '<button class="arm-df__form-control-submit-btn arm-df__form-group_button arm_close_account_btn" type="submit" ' . $btnAttr . '><span class="arm_spinner">' . $arm_loader_img . '</span>' . $submitBtnTxt . '</button>';
                $content .= '</div>';
                $content .= '</div>';
                $content .= '</div>';
                $content .= '</div>';
                $content .= '<div class="armclear"></div>';
                $content .= '<input type="hidden" name="arm_action" value="close_account"/>';
                $content .= '<input type="hidden" name="id" value="' . esc_attr($user_id) . '"/>';
                $arm_wp_nonce = wp_create_nonce( 'arm_wp_nonce' );
                $content .= '<input type="hidden" name="arm_wp_nonce" value="' . esc_attr($arm_wp_nonce) . '"/>';
                $content .= '<input type="hidden" name="_wpnonce" value="' . esc_attr($arm_wp_nonce) . '"/>';
                $content .= do_shortcode( '[armember_spam_filters]' );
                $content .= '</div>';
                $content .= '</form>';
                $content .= '</div>';
                $content .= '</div>';
                $content = apply_filters('arm_after_close_account_shortcode_content', $content, $atts);
            } else {
                $default_login_form_id = $arm_member_forms->arm_get_default_form_id('login');

                $arm_all_global_settings = $arm_global_settings->arm_get_all_global_settings();

                $page_settings = $arm_all_global_settings['page_settings'];
                $general_settings = $arm_all_global_settings['general_settings'];

                $login_page_id = (isset($page_settings['login_page_id']) && $page_settings['login_page_id'] != '' && $page_settings['login_page_id'] != 404 ) ? $page_settings['login_page_id'] : 0;
                if ($login_page_id == 0) {

                    if ($general_settings['hide_wp_login'] == 1) {
                        $login_page_url = ARM_HOME_URL;
                    } else {
                        $referral_url = wp_get_current_page_url();
                        $referral_url = (!empty($referral_url) && $referral_url != '') ? $referral_url : wp_get_current_page_url();
                        $login_page_url = wp_login_url($referral_url);
                    }
                } else {
                    $login_page_url = get_permalink($login_page_id) . '?arm_redirect=' . urlencode(wp_get_current_page_url());
                }
                $login_page_url = apply_filters('arm_modify_redirection_page_external', $login_page_url,0,$login_page_id);
                if (preg_match_all('/arm_redirect/', $login_page_url, $match) < 2) {
                    wp_redirect($login_page_url);
                }
            }
            $ARMember->enqueue_angular_script();
			
			$isEnqueueAll = $arm_global_settings->arm_get_single_global_settings('enqueue_all_js_css', 0);
            if($isEnqueueAll == '1'){
                $content .= '<script type="text/javascript" data-cfasync="false">
                                    jQuery(document).ready(function (){
                                        arm_do_bootstrap_angular();
                                    });';
                $content .= '</script>';
            }
			
            return $content;
        }

        function arm_membership_detail_shortcode_func($atts, $content, $tag) {
            global $ARMember, $arm_pay_per_post_feature;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            /* ====================/.Begin Set Shortcode Attributes./==================== */

            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            $default_membership_fields = ','.esc_html__( 'Membership Plan', 'ARMember' ) . ',' . esc_html__( 'Plan Type', 'ARMember' ) . ',' . esc_html__( 'Expires On', 'ARMember' ) . ',,';

            $default_short_code = array(
                'title' => esc_html__('Current Membership', 'ARMember'),
                'membership_label' => 'current_membership_expand_on,current_membership_is,current_membership_recurring_profile,current_membership_expired_on,action_button',
                'membership_value' => $default_membership_fields,
                'display_renew_button' => 'true',
                'renew_css' => '',
                'renew_hover_css' => '',
                'renew_text' => esc_html__('Renew', 'ARMember'),
                'make_payment_text' => esc_html__('Make Payment', 'ARMember'),
                'display_cancel_button' => 'true',
                'cancel_css' => '',
                'cancel_hover_css' => '',
                'cancel_text' => esc_html__('Cancel', 'ARMember'),
                'cancelled_text' => esc_html__('canceled', 'ARMember'),
                'display_update_card_button' => 'true',
                'update_card_css' => '',
                'update_card_hover_css' => '',
                'update_card_text' => esc_html__('Update Card', 'ARMember'),
                'setup_id' => '',
                'trial_active' => esc_html__('trial active', 'ARMember'),
                'cancel_message' => esc_html__('Your Subscription has been cancelled.', 'ARMember'),
                'message_no_record' => esc_html__('No membership found.', 'ARMember'),
                'current_page' => 0,
                'per_page' => 5,
                'plan_pagination_label'=>esc_html__('Membership','ARMember'),
                'post_pagination_label'=>esc_html__('Paid Post','ARMember'),
                'arm_member_panel'=> 0
            );
            $default_short_code = apply_filters('arm_membership_btn_filter', $default_short_code);
            $atts = shortcode_atts($default_short_code, $atts, $tag);

            $atts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $atts ); //phpcs:ignore
            extract($atts);

            $current_page = intval($current_page);
            $per_page = intval($per_page);
            $per_page = ($per_page > 0) ? $per_page : 5;

            /* ====================/.End Set Shortcode Attributes./==================== */
            global $wp, $wpdb, $current_user, $current_site, $arm_errors, $arm_member_forms, $ARMember, $arm_global_settings, $arm_subscription_plans, $arm_payment_gateways, $arm_membership_setup;
            $date_format = $arm_global_settings->arm_get_wp_date_format();
            $labels = explode(',', rtrim($atts['membership_label'], ','));
            $values = explode(',', rtrim($atts['membership_value'], ','));

            $arm_panel_labels = array();
            $arm_no_expand_cls = '';
            if( !empty($atts['arm_member_panel']) && count($labels) > 3){
                $arm_panel_labels = array_slice($labels, 0, 3);
                array_push($arm_panel_labels,'action_button');               
            }
            else{
                $arm_no_expand_cls = 'arm_no_expand_rows';
            }

            $ARMember->enqueue_angular_script(true);
            if (!wp_style_is('arm_lite_form_style_css', 'enqueued')) {
                wp_enqueue_style('arm_lite_form_style_css');
            }
            if (!wp_style_is('arm_form_style_css', 'enqueued')) {
                wp_enqueue_style('arm_form_style_css');
            }
            // $ARMember->set_front_css(2);

            if (is_user_logged_in()) {
                
                $ARMember->arm_session_start();

                $setup_plans = array();
                if (isset($setup_id) && $setup_id > 0) {
                    $setup_data = $arm_membership_setup->arm_get_membership_setup($setup_id);
                    $setup_plans = isset($setup_data['arm_setup_modules']['modules']['plans']) ? $setup_data['arm_setup_modules']['modules']['plans'] : array();
                } else {
                    $setup_data = $wpdb->get_row("SELECT * FROM `" . $ARMember->tbl_arm_membership_setup . "` ORDER BY `arm_setup_id`", ARRAY_A);//phpcs:ignore --Reason $ARMember->tbl_arm_membership_setup is a table name
                    if (!empty($setup_data)) {
                        $setup_id = isset($setup_data['arm_setup_id']) ? $setup_data['arm_setup_id'] : 0;
                        $setup_data['arm_setup_modules'] = arm_maybe_unserialize($setup_data['arm_setup_modules']);
                        $setup_plans = isset($setup_data['arm_setup_modules']['modules']['plans']) ? $setup_data['arm_setup_modules']['modules']['plans'] : array();
                    } else {
                        $setup_plans = $arm_subscription_plans->arm_get_all_active_subscription_plans();
                    }
                }
                $form_id = !empty($setup_data['arm_setup_modules']['modules']['forms']) ? $setup_data['arm_setup_modules']['modules']['forms'] : 101;
                $form = new ARM_Form('id', $form_id);
                do_action('arm_before_render_form', $form, $atts);
                $user_id = get_current_user_id();
                $user_plans = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                $user_plans = !empty($user_plans) ? $user_plans : array();        

                $user_posts = arm_get_user_meta($user_id, 'arm_user_post_ids', true);
                $user_posts = !empty($user_posts) ? $user_posts : array();             
                $effective_from = '';
                $user_future_plans = arm_get_user_meta($user_id, 'arm_user_future_plan_ids', true);
                $user_future_plans = !empty($user_future_plans) ? $user_future_plans : array();
                $arm_current_membership_container_class = 'arm_current_membership_container';
                $arm_current_membership_setup_container_class = 'arm_current_membership_setup_container';
                $arm_current_membership_back_container_class = 'arm_current_membership_back_container';
                $is_paid_post = 0;
                if($tag=="arm_purchased_paid_post_list"){
                    $is_paid_post = 1;
                    $arm_current_membership_container_class = 'arm_paid_post_current_membership_container';
                    $arm_current_membership_setup_container_class = 'arm_paid_post_current_membership_setup_container';
                    $arm_current_membership_back_container_class = 'arm_paid_post_current_membership_back_container';
                }
                
                $content = apply_filters('arm_before_current_membership_shortcode_content', $content, $atts);
                if(!empty($atts['arm_member_panel']))
                {
                    $content .= '<div class="arm_renewal_back_content_container '.$arm_current_membership_back_container_class.'" data-show_class="'.$arm_current_membership_container_class.'" data-setup_class="'.$arm_current_membership_setup_container_class.'" style="display:none"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M10 4L6 8L10 12" stroke="#4D5973" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg>'.esc_html__('Back','ARMember').'</div>';
                }
                $content .= "<div class='".esc_attr($arm_current_membership_container_class)."_loader_img'>";
                $content .= "</div>";               
                $content .= "<div class='arm_membership_setup_container ".$arm_current_membership_setup_container_class."'>";
                    $content .= "<div class='arm_membership_setup_inner_container'></div>";
                $content .= "</div>";
                $content .= "<div class='".esc_attr($arm_current_membership_container_class)." arm_shortcode_grid_container'>";
                $frontfontstyle = $arm_global_settings->arm_get_front_font_style();
                $content .=!empty($frontfontstyle['google_font_url']) ? '<link id="google-font" rel="stylesheet" type="text/css" href="' . $frontfontstyle['google_font_url'] . '" />' : ''; //phpcs:ignore
                $content .= '<style type="text/css">';
                $currentMembershipWrapperClass = ".{$arm_current_membership_container_class}";
                if (empty($renew_css)) {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_renew_subscription_button{ text-transform: none; " . $frontfontstyle['frontOptions']['button_font']['font'] . "}";
                } else {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_renew_subscription_button{" . $this->arm_br2nl($renew_css) . "}";
                }

                if (empty($renew_hover_css)) {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_renew_subscription_button:hover{" . $frontfontstyle['frontOptions']['button_font']['font'] . "}";
                } else {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_renew_subscription_button:hover{" . $this->arm_br2nl($renew_hover_css) . "}";
                }
                if (empty($cancel_css)) {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_cancel_subscription_button{text-transform: none; " . $frontfontstyle['frontOptions']['button_font']['font'] . "}";
                } else {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_cancel_subscription_button{" . $this->arm_br2nl($cancel_css) . "}";
                }
                if (empty($cancel_hover_css)) {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_cancel_subscription_button:hover{" . $frontfontstyle['frontOptions']['button_font']['font'] . "}";
                } else {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_cancel_subscription_button:hover{" . $this->arm_br2nl($cancel_hover_css) . "}";
                }

                if (empty($update_card_css)) {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_update_card_button_style{text-transform: none; " . $frontfontstyle['frontOptions']['button_font']['font'] . "}";
                } else {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_update_card_button_style{" . $this->arm_br2nl($update_card_css) . "}";
                }

                if (empty($update_card_hover_css)) {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_update_card_button_style:hover{" . $frontfontstyle['frontOptions']['button_font']['font'] . "}";
                } else {
                    $content .= " $currentMembershipWrapperClass .arm_current_membership_list_item .arm_update_card_button_style:hover{" . $this->arm_br2nl($update_card_hover_css) . "}";
                }

                $content = apply_filters('arm_add_current_membership_css_external',$content, $atts, $currentMembershipWrapperClass, $frontfontstyle);

                $content .= '</style>';
                if (!empty($title)) {
                    $content .= '<div class="arm_current_membership_heading_main arm_shortcode_grid_heading_main">' . $title . '</div>';
                    $content .= '<div class="armclear"></div>';
                }

                $formRandomID                  = $setup_id . '_' . arm_generate_random_code();

                if( !defined('MEMBERSHIPLITE_URL') )
                {
                    return;
                }

                $content .= '<form method="POST" class="arm_current_membership_form_container" data-random-id="' . esc_attr($formRandomID) . '">';
                $content .= '<input type="hidden" name="is_paid_post" value="'.esc_attr($is_paid_post).'">';
                $content .= '<div class="arm_setup_messages arm_form_message_container"></div>';
                $content .= '<div class="arm_template_loading" style="display: none;"><img src="' . MEMBERSHIPLITE_IMAGES_URL . '/loader.gif" alt="Loading.."></div>';
                $content .= "<div class='arm_current_membership_wrapper arm_shortcode_grid_wrapper' id='arm_tm_wrapper'>";
                $total_columns = 0;
                    $has_no = true;
                    $has_plan = true;
                    $has_start_date = true;
                    $has_end_date = true;
                    $has_trial_period = true;
                    $has_code= true;

                    $has_renew_date = true;
                    $has_remaining_occurence = true;
                    $has_recurring_profile = true;
                    $has_action_btn = true;
                    $has_plan_expand = true;
                    $expand_cols_lbl = array();
                    $expand_cols_val = array();
                    if (in_array('current_membership_no', $labels)) {
                        $label_key = array_search('current_membership_no', $labels);
                        $l_has_no = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('No.', 'ARMember');
                        if(!empty($atts['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('current_membership_no',$arm_panel_labels))
                        {
                            $has_no = false;
                            $expand_cols_lbl['current_membership_no'] = $l_has_no;
                        }
                    } else {
                        $has_no = false;
                    }

                    if (in_array('current_membership_is', $labels)) {
                        $label_key = array_search('current_membership_is', $labels);
                        $l_has_plan = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Membership Plan', 'ARMember');
                        if(!empty($atts['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('current_membership_is',$arm_panel_labels))
                        {
                            $has_plan = false;
                            $expand_cols_lbl['current_membership_is'] = $l_has_plan;
                        }
                    } else {
                        $has_plan = false;
                    }

                    if (in_array('current_membership_started_on', $labels)) {
                        $label_key = array_search('current_membership_started_on', $labels);
                        $l_start_date = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Start Date', 'ARMember');
                        if(!empty($atts['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('current_membership_started_on',$arm_panel_labels))
                        {
                            $has_start_date = false;
                            $expand_cols_lbl['current_membership_started_on'] = $l_start_date;
                        }
                    } else {
                        $has_start_date = false;
                    }
                   

                    if (in_array('current_membership_expired_on', $labels)) {
                        $label_key = array_search('current_membership_expired_on', $labels);
                        $l_end_date = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('End Date', 'ARMember');
                        if(!empty($atts['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('current_membership_expired_on',$arm_panel_labels))
                        {
                            $has_end_date = false;
                            $expand_cols_lbl['current_membership_expired_on'] = $l_end_date;    
                        }
                    } else {
                        $has_end_date = false;
                    }

                    if (in_array('current_membership_recurring_profile', $labels)) {
                        $label_key = array_search('current_membership_recurring_profile', $labels);
                        $l_recurring_profile = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Recurring Profile', 'ARMember');
                        if(!empty($atts['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('current_membership_recurring_profile',$arm_panel_labels))
                        {
                            $has_recurring_profile = false;
                            $expand_cols_lbl['current_membership_recurring_profile'] = $l_recurring_profile;    
                        }
                    } else {
                        $has_recurring_profile = false;
                    }

                    if (in_array('current_membership_remaining_occurence', $labels)) {
                        $label_key = array_search('current_membership_remaining_occurence', $labels);
                        $l_remaining_occurence = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Remaining Occurrence', 'ARMember');
                        if(!empty($atts['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('current_membership_remaining_occurence',$arm_panel_labels))
                        {
                            $has_remaining_occurence = false;
                            $l_remaining_occurence  = $l_remaining_occurence;
                        }
                    } else {
                        $has_remaining_occurence = false;
                    }

                    if (in_array('current_membership_next_billing_date', $labels)) {
                        $label_key = array_search('current_membership_next_billing_date', $labels);
                        $l_renew_date = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Renewal On', 'ARMember');
                        if(!empty($atts['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('current_membership_next_billing_date',$arm_panel_labels))
                        {
                            $has_renew_date = false;
                            $expand_cols_lbl['current_membership_next_billing_date'] = $l_renew_date;    
                        }
                    } else {
                        $has_renew_date = false;
                    }

                    if (in_array('trial_period', $labels)) {
                        $label_key = array_search('trial_period', $labels);
                        $l_trial_period = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Trial Period', 'ARMember');
                        if(!empty($atts['arm_member_panel']) && !empty($arm_panel_labels) && !in_array('trial_period',$arm_panel_labels))
                        {
                            $has_trial_period = false;
                            $expand_cols_lbl['trial_period'] = $l_trial_period;
                        }
                    } else {
                        $has_trial_period = false;
                    }

                    if (in_array('action_button', $labels)) {
                        $label_key = array_search('action_button', $labels);
                        $l_action_btn = !empty($values[$label_key]) ? $values[$label_key] : esc_html__('Action', 'ARMember');
                    } else {
                        $has_action_btn = false;
                    }
                    if (!empty($atts['arm_member_panel']) && count($expand_cols_lbl) > 0) {
                        $has_plan_expand = true;
                    }
                    else{
                        $has_plan_expand = false;
                    }
                    if (is_rtl()) {
                        $is_current_membership_class_rtl = 'is_current_membership_class_rtl';
                    } else {
                        $is_current_membership_class_rtl = '';
                    }
                    
                    $content .= "<div class='arm_current_membership_content " . esc_attr($is_current_membership_class_rtl) . " arm_shortcode_grid_content'>";
                    $content .= "<table class='arm_user_current_membership_list_table arm_front_grid arm_shortcode_grid_table' cellpadding='0' cellspacing='0' border='0'>";
                    $content .= "<thead>";
                    $content .= "<tr class='arm_current_membership_list_header arm_shortcode_grid_table_header' id='arm_current_membership_list_header'>";
                    if ($has_plan_expand):
                        $content .= "<th class='arm_cm_plan_expand_btn' id='arm_cm_plan_expand_btn'></th>";
                        $total_columns++;
                    endif;
                    if ($has_no) :
                        $content .= "<th class='arm_cm_sr_no' id='arm_cm_sr_no' data-field_data = 'current_membership_no'>{$l_has_no}</th>";
                        $total_columns++;
                    endif;
                    if ($has_plan) :
                        $content .= "<th class='arm_cm_plan_name' id='arm_cm_plan_name' data-field_data = 'current_membership_is'>{$l_has_plan}</th>";
                        $total_columns++;
                    endif;
                    if ($has_recurring_profile):
                        $content .= "<th class='arm_cm_plan_profile' id='arm_cm_plan_profile' data-field_data = 'current_membership_recurring_profile'>{$l_recurring_profile}</th>";
                        $total_columns++;
                    endif;
                    if ($has_start_date):
                        $content .= "<th class='arm_cm_plan_start_date' id='arm_cm_plan_start_date' data-field_data = 'current_membership_started_on'>{$l_start_date}</th>";
                        $total_columns++;
                    endif;
                    if ($has_end_date):
                        $content .= "<th class='arm_cm_plan_end_date' id='arm_cm_plan_end_date' data-field_data = 'current_membership_expired_on'>{$l_end_date}</th>";
                        $total_columns++;
                    endif;
                    if ($has_trial_period):
                        $content .= "<th class='arm_cm_plan_trial_period' id='arm_cm_plan_trial_period' data-field_data = 'trial_period'>{$l_trial_period}</th>";
                        $total_columns++;
                    endif;

                    if ($has_remaining_occurence):
                        $content .= "<th class='arm_cm_plan_remaining_occurence' id='arm_cm_plan_remaining_occurence' data-field_data = 'current_membership_remaining_occurence'>{$l_remaining_occurence}</th>";
                        $total_columns++;
                    endif;
                    if ($has_renew_date):
                        $content .= "<th class='arm_cm_plan_renew_date' id='arm_cm_plan_renew_date' data-field_data = 'current_membership_next_billing_date'>{$l_renew_date}</th>";
                        $total_columns++;
                    endif;

                    if ($has_action_btn):

                        if ($display_cancel_button == 'true' || $display_renew_button == 'true' || $display_update_card_button == 'true') {

                            if(!empty($atts['arm_member_panel'])){
                                $content .= "";
                            }
                            else{
                                $content .= "<th class='arm_cm_plan_action_btn' id='arm_cm_plan_action_btn'>".$l_action_btn."</th>";
                            }
                            $total_columns++;
                        }
                    endif;
                    
                    $content .= "</tr>";
                    $content .= "</thead>";
                

                $all_user_plans = $arm_subscription_plans->arm_member_memberships($user_id, $is_paid_post, $current_page, $per_page);
                $membership_count = $all_user_plans['total'];
                $user_all_plans = $all_user_plans['memberships'];
                if (!empty($user_all_plans)) {
                    
                    $sr_no = 0;
                    $change_plan_to_array = array();
                    foreach ($user_all_plans as $user_plan) {
                        $planData = arm_get_user_meta($user_id, 'arm_user_plan_' . $user_plan['plan_id'], true);
                        $curPlanDetail = !empty($planData['arm_current_plan_detail']) ? $planData['arm_current_plan_detail'] : '';
                        if(empty($curPlanDetail['arm_user_old_payment_mode']) && is_array($curPlanDetail))
                        {
                            unset($curPlanDetail['arm_user_old_payment_mode']);
                        }
                        if (!empty($curPlanDetail)) {
                            $plan_info = new ARM_Plan(0);
                            $plan_info->init((object) $curPlanDetail);
                        } else {
                            $plan_info = new ARM_Plan($user_plan['plan_id']);
                        }

                        $effective_from = !empty($planData['arm_subscr_effective']) ? $planData['arm_subscr_effective'] : '';

                        $arm_plan_is_suspended = '';
                        if (!empty($user_plan['is_suspended'])) {
                            $arm_plan_is_suspended = '<br/><span style="color: red;">(' . $user_plan['is_suspended_text'] . ')</span>';
                        }
                        if(isset($plan_info->name)){
                            $arm_paid_post_id = !empty($plan_info->isPaidPost) ? $plan_info->isPaidPost : 0;
                            if($is_paid_post==1) {
                                $plan_info->name = apply_filters('arm_modify_membership_plan_name_external',$plan_info->name,$arm_paid_post_id);
                            }else{
                                $plan_info->name = apply_filters('arm_modify_membership_plan_name_external',$plan_info->name,$user_plan['plan_id']);
                            }
                        }
                        
                        $content .="<tr class='arm_current_membership_list_item ".$arm_no_expand_cls." arm_current_membership_tr_" . esc_attr($user_plan['plan_id']) . " arm_shortcode_grid_list_item' id='arm_current_membership_tr_" . esc_attr($user_plan['plan_id']) . "' data-plan_id='". esc_attr($user_plan['plan_id']) ."' data-user_id='". esc_attr($user_id) ."'>";
                        if ($has_plan_expand):
                            $content .= "<td data-label='' class='arm_current_membership_list_item_expand arm_panel_grid_list_item_expand' id='arm_current_membership_list_item_expand_" . esc_attr($user_plan['plan_id']) . "' data-plan_id='".esc_attr($user_plan['plan_id'])."'><svg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16' fill='none' class='__web-inspector-hide-shortcut__'><path d='M6 4L10 8L6 12' stroke='#576582' stroke-width='1.3' stroke-linecap='round' stroke-linejoin='round'/></svg></td>";
                        endif;
                        if ($has_no){
                            $content .= "<td data-label='".esc_attr($l_has_no)."' class='arm_current_membership_list_item_plan_sr' id='arm_current_membership_list_item_plan_sr_" . esc_attr($user_plan['plan_id']) . "' data-field_data='current_membership_no'>" .  $user_plan['sr_no'] . "</td>";
                        } else {
                            $expand_cols_val['current_membership_no'] = $user_plan['sr_no'];
                        }
                        if ($has_plan){
                            $content .= "<td data-label='".esc_attr($l_has_plan)."' class='arm_current_membership_list_item_plan_name' id='arm_current_membership_list_item_plan_name_" . esc_attr($user_plan['plan_id']) . "' aria-label='".esc_html($plan_info->name)."' data-field_data='current_membership_is'>";
                            if($is_paid_post==1) {
                                $arm_paid_post_id = !empty($plan_info->isPaidPost) ? $plan_info->isPaidPost : 0;
                                $content .= "<a href=". esc_url(get_permalink($arm_paid_post_id))." target='_blank'>" . wp_unslash($plan_info->name) . "</a>";  
                            } else {
                                $content .= wp_unslash($plan_info->name);
                            }
                            $content .=  " " . $arm_plan_is_suspended;
                            if(empty($is_paid_post)) {
                                $content = apply_filters('arm_content_after_membership_plan_name_external',$content,$user_id,$user_plan['plan_id'],$planData);
                            }
                            $content .=  "</td>";
                        } else {
                            $content_plan_name = wp_unslash($plan_info->name);
                            if($is_paid_post==1) {
                                $arm_paid_post_id = !empty($plan_info->isPaidPost) ? $plan_info->isPaidPost : 0;
                                $content_plan_name = "<a href=". esc_url(get_permalink($arm_paid_post_id))." target='_blank'>" . wp_unslash($plan_info->name) . "</a>";  
                            }
                            $expand_cols_val['current_membership_is'] = $content_plan_name;
                        }
                        if ($has_recurring_profile){
                            $content .= "<td data-label='".esc_attr($l_recurring_profile)."' class='arm_current_membership_list_item_plan_profile' id='arm_current_membership_list_item_plan_profile_" . esc_attr($user_plan['plan_id']) . "' aria-label='".esc_html($user_plan['recurring_profile_html'])."' data-field_data='current_membership_recurring_profile'>";

                            $content .= $user_plan['recurring_profile_html'];

                            $content .="</td>";
                        } else { 
                            $expand_cols_val['current_membership_recurring_profile'] = $user_plan['recurring_profile_html'];
                        }                       
                        if ($has_start_date){
                            $content .= "<td data-label='".esc_attr($l_start_date)."' class='arm_current_membership_list_item_plan_start' id='arm_current_membership_list_item_plan_start_" . esc_attr($user_plan['plan_id']) . "' aria-label='".esc_html($user_plan['start_date'])."' data-field_data='current_membership_started_on'>";
                            if(!empty($user_plan['start_date'])){
                               $content .=  $user_plan['start_date'];
                            }
                            if (!empty($user_plan['is_trial']) && !empty($atts['trial_active'])) {
                                $content.="<br/><span class='arm_current_membership_trial_active'>(".$atts['trial_active'].")</span>";
                            }
                            $content .= "</td>";   
                        } else {
                            $str_date = '';
                            if(!empty($user_plan['start_date'])){
                                $str_date =  $user_plan['start_date'];
                             }
                             
                             if (!empty($user_plan['is_trial']) && !empty($atts['trial_active'])) {
                                $str_date .= "<br/><span class='arm_current_membership_trial_active'>(".$atts['trial_active'].")</span>";
                             }                           
                            $expand_cols_val['current_membership_started_on'] = $str_date;
                        }
                        if ($has_end_date){
                            $content .= "<td data-label='".esc_attr($l_end_date)."' class='arm_current_membership_list_item_plan_end' id='arm_current_membership_list_item_plan_end_" . esc_attr($user_plan['plan_id']) . "' aria-label='".esc_html($user_plan['end_date'])."' data-field_data='current_membership_expired_on'>";
                            if (!empty($user_plan['end_date'])) {
                                $content .= $user_plan['end_date'];
                            } else {
                                $content .= "-";
                            }
                            $content.= "</td>";
                        }
                        else{
                            $str_end_date = '';
                            if (!empty($user_plan['end_date'])) {
                                $str_end_date = $user_plan['end_date'];
                            } else {
                                $str_end_date = "";
                            }
                            $expand_cols_val['current_membership_expired_on'] = !empty($str_end_date) ? $str_end_date : esc_html__('Never Expires','ARMember');
                        }
                        if ($has_remaining_occurence){

                            $content .= "<td data-label='".esc_attr($l_renew_date)."' class='arm_current_membership_list_item_remaining_occurence' id='arm_current_membership_list_item_remaining_occurence_" . esc_attr($user_plan['plan_id']) . "' aria-label='".esc_html($user_plan['remaining_occurence'])."' data-field_data='current_membership_remaining_occurence'>";
                            $content .= $user_plan['remaining_occurence'];
                            $content .="</td>";
                        }
                        else{
                            $expand_cols_val['current_membership_remaining_occurence'] = $user_plan['remaining_occurence'];
                        }
                        if ($has_trial_period){

                            $content .= "<td data-label='".esc_attr($l_trial_period)."' class='arm_current_membership_list_item_plan_trial_period' id='arm_current_membership_list_item_plan_trial_period_" . esc_attr($user_plan['plan_id']) . "' aria-label='".esc_html($user_plan['trial_period'])."' data-field_data='trial_period'>";
                            if (!empty($user_plan['is_trial'])) {
                                $content .= $user_plan['trial_period'];
                            } else {
                                $content .= '-';
                            }

                            $content .="</td>";
                        }
                        else{

                            $trl_period = "-";
                            if (!empty($user_plan['is_trial'])) {
                                $trl_period = $user_plan['trial_period'];
                            }
                            $expand_cols_val['trial_period'] = $trl_period;
                        }
                        if ($has_renew_date){
                            $content .= "<td data-label='".esc_attr($l_renew_date)."' class='arm_current_membership_list_item_renew_date' id='arm_current_membership_list_item_renew_date_" . esc_attr($user_plan['plan_id']) . "' aria-label='".esc_html($user_plan['renew_date'])."' data-field_data='current_membership_next_billing_date'>";

                            $content.= $user_plan['renew_date'];

                            $next_cycle_due = '';
                            if(!empty($user_plan['next_cycle_due'])){
                                    $next_cycle_due = "<br/>(". $user_plan['remaining_occurence']." ".esc_html__('cycles due', 'ARMember').")";
                            }
                            $grace_message = '';
                            if(!empty($grace_period_end['grace_period_end'])){
                                $grace_message .= "<br/>( ".esc_html__('grace period expires on', 'ARMember')." ".$grace_period_end['grace_period_end']." )";
                            }
                            $user_payment_mode = '';
                            if (!empty($user_plan['user_payment_mode'])) {
                                $user_payment_mode = '<br>( '.$user_plan['user_payment_mode']." )";
                            }
                            $content .=$next_cycle_due.$grace_message.$user_payment_mode."</td>";
                        }else{
                            $plan_cycle_due_date = $user_plan['renew_date'];
                            if(!empty($user_plan['next_cycle_due'])){
                                    $plan_cycle_due_date .= "<br/>(". $user_plan['remaining_occurence']." ".esc_html__('cycles due', 'ARMember').")";
                            }
                            $grace_message = '';
                            if(!empty($grace_period_end['grace_period_end'])){
                                $grace_message .= "<br/>( ".esc_html__('grace period expires on', 'ARMember')." ".$grace_period_end['grace_period_end']." )";
                            }
                            $user_payment_mode = '';
                            if (!empty($user_plan['user_payment_mode'])) {
                                $user_payment_mode = '<br>( '.$user_plan['user_payment_mode']." )";
                            }
                            
                            $plan_cycle_due = $plan_cycle_due_date.$grace_message.$user_payment_mode;
                            $expand_cols_val['current_membership_next_billing_date'] = $plan_cycle_due;
                        }                       
                        if ($has_action_btn):
                            $arm_disable_button = '';
                            if ($setup_id == '' || $setup_id == '0') {
                                $arm_disable_button = 'disabled';
                            }
                            else{
                                $setup_data = $arm_membership_setup->arm_get_membership_setup($setup_id);
                                if(empty($setup_data)){
                                    $arm_disable_button = 'disabled';
                                }
                            }
                            if ($display_cancel_button == 'true' || $display_renew_button == 'true' || $display_update_card_button == 'true'){
                                $content .= "<td class='arm_cm_plan_action_btn_container arm_shortcode_action_container' data-label='".esc_attr($l_action_btn)."'>";
                                $arm_is_plan_cancelled_cls = '';
                                if($user_plan['is_plan_cancelled'] == 'yes'){
                                    $arm_is_plan_cancelled_cls = 'is_plan_cancelled hidden_section';
                                }
                                $content .= "<div id='arm_cm_plan_action_btn' class='arm_shortcode_grid_action_container arm_shortcode_action_container arm_current_membership_list_item_action_btn_" . esc_attr($user_plan['plan_id']) . "' data-label='".esc_attr($l_action_btn)."' class=''>";

                                $arm_action_content = '';

                                if(!in_array($user_plan['plan_id'], $user_future_plans)){
                                    if ($display_renew_button == 'true' && !$plan_info->is_lifetime() && !$plan_info->is_free() && $user_plan['is_plan_cancelled'] != 'yes') {
                                        if(empty($atts['arm_member_panel'])){
                                            $make_payment_content = '<div class="arm_cm_renew_btn_div"><button type="button" class= "arm_renew_subscription_button" data-plan_id="' . esc_attr($user_plan['plan_id']) . '" ' . $arm_disable_button .' data-is_paid_post="'.esc_attr($is_paid_post).'">' . $make_payment_text . '</button></div>';
                                        }
                                        else{
                                            $make_payment_content = '<div class="arm_cm_renew_btn_div arm_tooltip" data-tooltip="' . $make_payment_text . '"><button type="button" class= "arm_renew_subscription_button" data-plan_id="' . esc_attr($user_plan['plan_id']) . '" ' . $arm_disable_button .' data-is_paid_post="'.esc_attr($is_paid_post).'"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M18.0001 10C18.0001 14.4161 14.4161 18.0001 10 18.0001C5.58402 18.0001 2.888 13.5521 2.888 13.5521M2.888 13.5521H6.50402M2.888 13.5521V17.5521M2 10C2 5.58402 5.55202 2 10 2C15.3361 2 18.0001 6.44802 18.0001 6.44802M18.0001 6.44802V2.448M18.0001 6.44802H14.4481" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button></div>';
                                        }
                                        if($user_plan['change_plan'] == '' || $effective_from == '' || empty($effective_from) || empty($user_plan['change_plan'])){
                                            if(empty($atts['arm_member_panel']))
                                            {
                                                $renew_content = '<div class="arm_cm_renew_btn_div"><button type="button" class= "arm_renew_subscription_button" data-plan_id="' . esc_attr($user_plan['plan_id']) . '" ' . $arm_disable_button .  ' data-is_paid_post="'.esc_attr($is_paid_post).'">' . $renew_text . '</button></div>';
                                            }
                                            else{
                                                $renew_content = '<div class="arm_cm_renew_btn_div arm_tooltip" data-tooltip="' . $renew_text . '"><button type="button" class= "arm_renew_subscription_button" data-plan_id="' . esc_attr($user_plan['plan_id']) . '" ' . $arm_disable_button .  ' data-is_paid_post="'.esc_attr($is_paid_post).'"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M18.0001 10C18.0001 14.4161 14.4161 18.0001 10 18.0001C5.58402 18.0001 2.888 13.5521 2.888 13.5521M2.888 13.5521H6.50402M2.888 13.5521V17.5521M2 10C2 5.58402 5.55202 2 10 2C15.3361 2 18.0001 6.44802 18.0001 6.44802M18.0001 6.44802V2.448M18.0001 6.44802H14.4481" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button></div>';
                                            }
                                        }
                                        else{
                                            $renew_content = '';
                                        }
                                        if ($user_plan['is_plan_cancelled'] == 'yes') {
                                            $renew_content = '';
                                        }
                                        if ($plan_info->is_recurring()) {

                                            if ($user_plan['payment_mode'] == 'manual_subscription') {
                                                if ($user_plan['recurring_time'] == 'infinite') {
                                                    $arm_action_content .= $make_payment_content;
                                                } else {
                                                    if ($user_plan['remaining_occurence'] > 0) {
                                                        $arm_action_content .= $make_payment_content;
                                                    } else {
                                                        $now = current_time('mysql');
                                                        $arm_last_payment_status = $wpdb->get_var($wpdb->prepare("SELECT `arm_transaction_status` FROM `" . $ARMember->tbl_arm_payment_log . "` WHERE `arm_user_id`=%d AND `arm_plan_id`=%d AND `arm_created_date`<=%s ORDER BY `arm_log_id` DESC LIMIT 0,1", $user_id, $user_plan['plan_id'], $now)); //phpcs:ignore --Reason $ARMember->tbl_arm_payment_log is a table name
                                                        if($arm_last_payment_status == 'failed'){
                                                            if(!empty($expire_plan)){
                                                                if(strtotime($now) < $expire_plan){
                                                                    $arm_action_content .= $make_payment_content;
                                                                }
                                                                else{
                                                                    $arm_action_content .= $renew_content;
                                                                }
                                                            }
                                                            else{
                                                                $arm_action_content .= $make_payment_content; 
                                                            }
                                                        }
                                                        else{
                                                            $arm_action_content .= $renew_content;
                                                        }
                                                    }
                                                }
                                            } else {
                                                if ($user_plan['recurring_time'] != 'infinite') {
                                                    if ($user_plan['remaining_occurence'] == 0) {
                                                        $now = current_time('mysql');
                                                        $arm_last_payment_status = $wpdb->get_var($wpdb->prepare("SELECT `arm_transaction_status` FROM `" . $ARMember->tbl_arm_payment_log . "` WHERE `arm_user_id`=%d AND `arm_plan_id`=%d AND `arm_created_date`<=%s ORDER BY `arm_log_id` DESC LIMIT 0,1", $user_id, $user_plan['plan_id'], $now));//phpcs:ignore --Reason $ARMember->tbl_arm_payment_log is a table name
                                                        if($arm_last_payment_status == 'failed'){
                                                            if(!empty($expire_plan)){
                                                                if(strtotime($now) < $expire_plan){
                                                                    $arm_action_content .= $make_payment_content;
                                                                }
                                                                else{
                                                                    $arm_action_content .= $renew_content;
                                                                }
                                                            }
                                                            else{
                                                                $arm_action_content .= $make_payment_content; 
                                                            }
                                                        }
                                                        else{
                                                            $arm_action_content .= $renew_content;
                                                        }
                                                    }
                                                }
                                            }
                                        } else {
                                            $arm_action_content .= $renew_content;
                                        }
                                    }
                                    if((isset($display_cancel_button) && $display_cancel_button == 'true') && !$plan_info->is_lifetime() && !$plan_info->is_free() && (isset($user_plan['is_plan_cancelled']) && $user_plan['is_plan_cancelled'] != 'yes') && !$plan_info->is_recurring()) {
                                        if(empty($atts['arm_member_panel']))
                                        {
                                            $arm_action_content .= '<div class="arm_cm_cancel_btn_div" id="arm_cm_cancel_btn_div_' . esc_attr($user_plan['plan_id']) . '"><button type="button" id="arm_cancel_subscription_link_' . esc_attr($user_plan['plan_id']) . '" class="arm_cancel_subscription_button arm_cancel_membership_link" data-plan_id = "' . esc_attr($user_plan['plan_id']) . '">'.$cancel_text.'</button><img src="' . MEMBERSHIPLITE_IMAGES_URL . '/arm_loader.gif" id="arm_field_loader_img_' . esc_attr($user_plan['plan_id']) . '" style="display: none;"/></div>';
                                        }
                                        else{
                                            $arm_action_content .= '<div class="arm_cm_cancel_btn_div arm_tooltip" data-tooltip="'.esc_html__('Cancel Subscription','ARMember').'" id="arm_cm_cancel_btn_div_' . esc_attr($user_plan['plan_id']) . '"><button type="button" id="arm_cancel_subscription_link_' . esc_attr($user_plan['plan_id']) . '" class="arm_cancel_subscription_button arm_cancel_membership_link" data-plan_id = "' . esc_attr($user_plan['plan_id']) . '"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M16 4.00005L4.00005 16M4 4L16 16" stroke="#576582" stroke-width="1.5" stroke-linecap="round"/></svg></button><img src="' . MEMBERSHIPLITE_IMAGES_URL . '/arm_loader.gif" id="arm_field_loader_img_' . esc_attr($user_plan['plan_id']) . '" style="display: none;"/></div>';
                                        }
                                    }

                                    if($plan_info->is_lifetime() || $plan_info->is_free()) {
                                        if((isset($display_cancel_button) && $display_cancel_button == 'true') && (isset($user_plan['is_plan_cancelled']) && $user_plan['is_plan_cancelled'] != 'yes')) {
                                            if(empty($atts['arm_member_panel'])){
                                                $arm_action_content .= '<div class="arm_cm_cancel_btn_div" id="arm_cm_cancel_btn_div_' . esc_attr($user_plan['plan_id']) . '"><button type="button" id="arm_cancel_subscription_link_' . esc_attr($user_plan['plan_id']) . '" class="arm_cancel_subscription_button arm_cancel_membership_link" data-plan_id = "' . esc_attr($user_plan['plan_id']) . '">'.$cancel_text.'</button><img src="' . MEMBERSHIPLITE_IMAGES_URL . '/arm_loader.gif" id="arm_field_loader_img_' . esc_attr($user_plan['plan_id']) . '" style="display: none;"/></div>';
                                            }
                                            else{
                                                $arm_action_content .= '<div class="arm_cm_cancel_btn_div arm_tooltip" data-tooltip="'.$cancel_text.'" id="arm_cm_cancel_btn_div_' . esc_attr($user_plan['plan_id']) . '"><button type="button" id="arm_cancel_subscription_link_' . esc_attr($user_plan['plan_id']) . '" class="arm_cancel_subscription_button arm_cancel_membership_link" data-plan_id = "' . esc_attr($user_plan['plan_id']) . '"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M16 4.00005L4.00005 16M4 4L16 16" stroke="#576582" stroke-width="1.5" stroke-linecap="round"/></button><img src="' . MEMBERSHIPLITE_IMAGES_URL . '/arm_loader.gif" id="arm_field_loader_img_' . esc_attr($user_plan['plan_id']) . '" style="display: none;"/></div>';
                                            }
                                        }  
                                    }

                                    if ($plan_info->is_recurring()) 
                                    {
                                        if($display_update_card_button == 'true' && $user_plan['payment_mode'] == 'auto_debit_subscription' && $user_plan['is_plan_cancelled'] != 'yes')
                                        {
                                            if($planData['arm_user_gateway']=='paypal')
                                            {
                                                $active_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();

                                                $pg_options = $active_gateways[$planData['arm_user_gateway']];
                                                $sandbox = (isset($pg_options['paypal_payment_mode']) && $pg_options['paypal_payment_mode'] == 'sandbox') ? TRUE : FALSE;
                                                if($sandbox) {
                                                    $paypal_url = 'https://www.sandbox.paypal.com/myaccount/wallet';
                                                } else {
                                                    $paypal_url = 'https://www.paypal.com/myaccount/wallet';
                                                }
                                                if(empty($atts['arm_member_panel'])){
                                                    $arm_action_content .= '<div class="arm_cm_update_btn_div"><a href="'.$paypal_url.'" target="_blank"><button type="button" class= "arm_update_card_button_style">' . $update_card_text . '</button></a></div>';
                                                }
                                                else{
                                                    $arm_action_content .= '<div class="arm_cm_update_btn_div arm_tooltip" data-tooltip="'.$update_card_text.'"><a href="'.$paypal_url.'" target="_blank"><button type="button" class= "arm_update_card_button_style"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M18.3333 7.91663C18.3025 6.03996 18.1583 4.95579 17.4633 4.17746C17.322 4.01936 17.1673 3.87381 17.0008 3.74246C15.955 2.91663 14.3883 2.91663 11.255 2.91663H8.75332C5.61999 2.91663 4.05332 2.91663 3.00666 3.74163C2.84017 3.87324 2.68542 4.01907 2.54416 4.17746C1.66666 5.16079 1.66666 6.63579 1.66666 9.58329C1.66666 12.5308 1.66666 14.005 2.54416 14.9891C2.68527 15.1469 2.83943 15.2919 3.00666 15.4241C4.05332 16.25 5.61999 16.25 8.75332 16.25H9.16666" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M1.66666 7.08325H18.3333" stroke="#576582" stroke-width="1.5" stroke-linejoin="round"/><path d="M16.1108 10.4166L16.7975 11.0483C16.9467 11.195 17.0208 11.2683 16.995 11.3308C16.9692 11.3933 16.8625 11.3933 16.6517 11.3933H14.065C12.74 11.3933 11.6667 12.4483 11.6667 13.75C11.6667 14.0433 11.7217 14.325 11.8208 14.5833M13.8892 17.0833L13.2025 16.4516C13.0533 16.305 12.9792 16.2316 13.005 16.1691C13.0308 16.1066 13.1375 16.1066 13.3483 16.1066H15.935C17.26 16.1066 18.3333 15.0516 18.3333 13.75C18.3333 13.4566 18.2783 13.175 18.1792 12.9166" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button></a></div>';
                                                }
                                            }
                                            else if($planData['arm_user_gateway']=='2checkout')
                                            {
                                                $active_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();

                                                $pg_options = $active_gateways[$planData['arm_user_gateway']];
                                                $sandbox = (isset($pg_options['payment_mode']) && $pg_options['payment_mode'] == 'sandbox') ? TRUE : FALSE;
                                                if($sandbox) {
                                                    $two_checkout_url = 'https://sandbox.2checkout.com/sandbox/sales/customer/change_billing_method';
                                                } else {
                                                    $two_checkout_url = 'https://www.2checkout.com/va/sales/customer/change_billing_method';
                                                }
                                                if(empty($atts['arm_member_panel'])){
                                                    $arm_action_content .= '<div class="arm_cm_update_btn_div"><a href="'.esc_url($two_checkout_url).'" target="_blank"><button type="button" class= "arm_update_card_button_style">' . $update_card_text . '</button></a></div>';
                                                }
                                                else{
                                                    $arm_action_content .= '<div class="arm_cm_update_btn_div arm_tooltip arm_margin_0" data-tooltip="'.$update_card_text.'"><a href="'.esc_url($two_checkout_url).'" target="_blank"><button type="button" class= "arm_update_card_button_style"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M18.3333 7.91663C18.3025 6.03996 18.1583 4.95579 17.4633 4.17746C17.322 4.01936 17.1673 3.87381 17.0008 3.74246C15.955 2.91663 14.3883 2.91663 11.255 2.91663H8.75332C5.61999 2.91663 4.05332 2.91663 3.00666 3.74163C2.84017 3.87324 2.68542 4.01907 2.54416 4.17746C1.66666 5.16079 1.66666 6.63579 1.66666 9.58329C1.66666 12.5308 1.66666 14.005 2.54416 14.9891C2.68527 15.1469 2.83943 15.2919 3.00666 15.4241C4.05332 16.25 5.61999 16.25 8.75332 16.25H9.16666" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M1.66666 7.08325H18.3333" stroke="#576582" stroke-width="1.5" stroke-linejoin="round"/><path d="M16.1108 10.4166L16.7975 11.0483C16.9467 11.195 17.0208 11.2683 16.995 11.3308C16.9692 11.3933 16.8625 11.3933 16.6517 11.3933H14.065C12.74 11.3933 11.6667 12.4483 11.6667 13.75C11.6667 14.0433 11.7217 14.325 11.8208 14.5833M13.8892 17.0833L13.2025 16.4516C13.0533 16.305 12.9792 16.2316 13.005 16.1691C13.0308 16.1066 13.1375 16.1066 13.3483 16.1066H15.935C17.26 16.1066 18.3333 15.0516 18.3333 13.75C18.3333 13.4566 18.2783 13.175 18.1792 12.9166" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button></a></div>';
                                                }
                                            }
                                            else if( $planData['arm_user_gateway']=='authorize_net' )
                                            {
                                                if(empty($atts['arm_member_panel'])){
                                                    $arm_action_content .= '<div class="arm_cm_update_btn_div"><button type="button" class= "arm_update_card_button arm_update_card_button_style" data-plan_id="' . esc_attr($user_plan['plan_id']) . '" ' . $arm_disable_button .'>' . $update_card_text . '</button></div>';
                                                }
                                                else{
                                                    $arm_action_content .= '<div class="arm_cm_update_btn_div arm_tooltip" data-tooltip="'.$update_card_text.'"><button type="button" class= "arm_update_card_button arm_update_card_button_style" data-plan_id="' . esc_attr($user_plan['plan_id']) . '" ' . $arm_disable_button .'><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M18.3333 7.91663C18.3025 6.03996 18.1583 4.95579 17.4633 4.17746C17.322 4.01936 17.1673 3.87381 17.0008 3.74246C15.955 2.91663 14.3883 2.91663 11.255 2.91663H8.75332C5.61999 2.91663 4.05332 2.91663 3.00666 3.74163C2.84017 3.87324 2.68542 4.01907 2.54416 4.17746C1.66666 5.16079 1.66666 6.63579 1.66666 9.58329C1.66666 12.5308 1.66666 14.005 2.54416 14.9891C2.68527 15.1469 2.83943 15.2919 3.00666 15.4241C4.05332 16.25 5.61999 16.25 8.75332 16.25H9.16666" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M1.66666 7.08325H18.3333" stroke="#576582" stroke-width="1.5" stroke-linejoin="round"/><path d="M16.1108 10.4166L16.7975 11.0483C16.9467 11.195 17.0208 11.2683 16.995 11.3308C16.9692 11.3933 16.8625 11.3933 16.6517 11.3933H14.065C12.74 11.3933 11.6667 12.4483 11.6667 13.75C11.6667 14.0433 11.7217 14.325 11.8208 14.5833M13.8892 17.0833L13.2025 16.4516C13.0533 16.305 12.9792 16.2316 13.005 16.1691C13.0308 16.1066 13.1375 16.1066 13.3483 16.1066H15.935C17.26 16.1066 18.3333 15.0516 18.3333 13.75C18.3333 13.4566 18.2783 13.175 18.1792 12.9166" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button></div>';
                                                }
                                            } else if( $planData['arm_user_gateway'] == 'stripe' ){
                                                $active_gateways = $arm_payment_gateways->arm_get_active_payment_gateways();

                                                $pg_options = isset( $active_gateways['stripe'] ) ? $active_gateways['stripe'] : array();

                                                if( !empty($pg_options['stripe_payment_method']) && 'fields' == $pg_options['stripe_payment_method'] ){
                                                    if(empty($atts['arm_member_panel'])){
                                                        $arm_action_content .= '<div class="arm_cm_update_btn_div"><button type="button" class= "arm_update_card_button arm_update_card_button_style" data-plan_id="' . esc_attr($user_plan['plan_id']) . '" ' . $arm_disable_button .'>' . $update_card_text . '</button></div>';
                                                    }
                                                    else{
                                                        $arm_action_content .= '<div class="arm_cm_update_btn_div arm_tooltip arm_margin_0" data-tooltip="'.$update_card_text.'"><button type="button" class= "arm_update_card_button arm_update_card_button_style" data-plan_id="' . esc_attr($user_plan['plan_id']) . '" ' . $arm_disable_button .'><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M18.3333 7.91663C18.3025 6.03996 18.1583 4.95579 17.4633 4.17746C17.322 4.01936 17.1673 3.87381 17.0008 3.74246C15.955 2.91663 14.3883 2.91663 11.255 2.91663H8.75332C5.61999 2.91663 4.05332 2.91663 3.00666 3.74163C2.84017 3.87324 2.68542 4.01907 2.54416 4.17746C1.66666 5.16079 1.66666 6.63579 1.66666 9.58329C1.66666 12.5308 1.66666 14.005 2.54416 14.9891C2.68527 15.1469 2.83943 15.2919 3.00666 15.4241C4.05332 16.25 5.61999 16.25 8.75332 16.25H9.16666" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M1.66666 7.08325H18.3333" stroke="#576582" stroke-width="1.5" stroke-linejoin="round"/><path d="M16.1108 10.4166L16.7975 11.0483C16.9467 11.195 17.0208 11.2683 16.995 11.3308C16.9692 11.3933 16.8625 11.3933 16.6517 11.3933H14.065C12.74 11.3933 11.6667 12.4483 11.6667 13.75C11.6667 14.0433 11.7217 14.325 11.8208 14.5833M13.8892 17.0833L13.2025 16.4516C13.0533 16.305 12.9792 16.2316 13.005 16.1691C13.0308 16.1066 13.1375 16.1066 13.3483 16.1066H15.935C17.26 16.1066 18.3333 15.0516 18.3333 13.75C18.3333 13.4566 18.2783 13.175 18.1792 12.9166" stroke="#576582" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button></div>';
                                                    }
                                                }
                                                else {
						   $arm_is_display_card_for_stripe = false;
						   $arm_is_display_card_for_stripe = apply_filters('arm_display_update_card_button_from_outside', false, $planData['arm_user_gateway'], $planData );
						   if( !empty($arm_is_display_card_for_stripe) ) {

                                                    $updated_card_button_outside = '';

                                                    $is_member_panel = !empty($atts['arm_member_panel']) ? 1 : 0;

                                                    $planData['arm_member_panel'] = $is_member_panel;

                                                    $updated_card_button_outside = apply_filters( 'arm_render_update_card_button_from_outside', $updated_card_button_outside,  $planData['arm_user_gateway'], $planData, $user_plan['plan_id'], $arm_disable_button, $update_card_text, );
                                                    
                                                    $arm_action_content .= $updated_card_button_outside;
                                                   } 
					       }
                                                
                                            } else {
                                                if( apply_filters('arm_display_update_card_button_from_outside', false, $planData['arm_user_gateway'], $planData ) ){

                                                    $updated_card_button_outside = '';

                                                    $is_member_panel = !empty($atts['arm_member_panel']) ? 1 : 0;

                                                    $planData['arm_member_panel'] = $is_member_panel;

                                                    $updated_card_button_outside = apply_filters( 'arm_render_update_card_button_from_outside', $updated_card_button_outside,  $planData['arm_user_gateway'], $planData, $user_plan['plan_id'], $arm_disable_button, $update_card_text, );
                                                    
                                                    $arm_action_content .= $updated_card_button_outside;
                                                }
                                            } 
                                            $arm_card_btn_default = '';
                                            $arm_action_content .= apply_filters("arm_get_gateways_update_card_detail_btn", $arm_card_btn_default, $planData, $user_plan['plan_id'], $update_card_text);
                                        }
                                        $arm_user_pln_gateway = !empty($planData['arm_user_gateway']) ? $planData['arm_user_gateway'] : '';
                                        $arm_action_content = apply_filters("arm_add_current_membership_action_btn_external", $arm_action_content, $user_plan, $planData, $arm_user_pln_gateway, $atts);
                                        
                                        if ($display_cancel_button == 'true') {
                                            if($user_plan['change_plan'] == '' || $effective_from == '' || empty($effective_from) || empty($user_plan['change_plan'])){
                                                if (isset($user_plan['is_plan_cancelled']) && $user_plan['is_plan_cancelled'] == 'yes') {
                                                    if(empty($atts['arm_member_panel'])){
                                                        $arm_action_content .= '<div class="arm_cm_cancel_btn_div" id="arm_cm_cancel_btn_div_' . esc_attr($user_plan['plan_id']) . '"><button type="button" id="arm_cancel_subscription_link_' . esc_attr($user_plan['plan_id']) . '" class= "arm_cancel_subscription_button" data-plan_id = "' . esc_attr($user_plan['plan_id']) . '" style="cursor: default;" disabled="disabled">' . $cancelled_text .'</button></div>';
                                                    }
                                                    else{
                                                        $arm_action_content .= '<div class="arm_cm_cancel_btn_div arm_tooltip" data-tooltip="'.$cancel_text.'" id="arm_cm_cancel_btn_div_' . esc_attr($user_plan['plan_id']) . '"><button type="button" id="arm_cancel_subscription_link_' . esc_attr($user_plan['plan_id']) . '" class= "arm_cancel_subscription_button" data-plan_id = "' . esc_attr($user_plan['plan_id']) . '" style="cursor: default;" disabled="disabled">' . $cancelled_text .'</button></div>';
                                                    }
                                                } else {
                                                    if(empty($atts['arm_member_panel'])){
                                                        $arm_action_content .= '<div class="arm_cm_cancel_btn_div" id="arm_cm_cancel_btn_div_' . esc_attr($user_plan['plan_id']) . '"><button type="button" id="arm_cancel_subscription_link_' . esc_attr($user_plan['plan_id']) . '" class= "arm_cancel_subscription_button arm_cancel_membership_link" data-plan_id = "' . esc_attr($user_plan['plan_id']) . '">'.$cancel_text.'</button><img src="' . MEMBERSHIPLITE_IMAGES_URL . '/arm_loader.gif" id="arm_field_loader_img_' . esc_attr($user_plan['plan_id']) . '" style="display: none;"/></div>';
                                                    }
                                                    else{
                                                        $arm_action_content .= '<div class="arm_cm_cancel_btn_div arm_tooltip" data-tooltip="'.$cancel_text.'" id="arm_cm_cancel_btn_div_' . esc_attr($user_plan['plan_id']) . '"><button type="button" id="arm_cancel_subscription_link_' . esc_attr($user_plan['plan_id']) . '" class= "arm_cancel_subscription_button arm_cancel_membership_link" data-plan_id = "' . esc_attr($user_plan['plan_id']) . '"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M16 4.00005L4.00005 16M4 4L16 16" stroke="#576582" stroke-width="1.5" stroke-linecap="round"/></svg></button><img src="' . MEMBERSHIPLITE_IMAGES_URL . '/arm_loader.gif" id="arm_field_loader_img_' . esc_attr($user_plan['plan_id']) . '" style="display: none;"/></div>';
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                                if(!empty($atts['arm_member_panel']) && !empty($arm_action_content)){
                                    $content .= "<div class='arm_current_membership_action_div arm_shortcode_grid_action_div ".$arm_is_plan_cancelled_cls."'>";
                                    $content .= $arm_action_content;
                                    $content .= '</div>';
                                }
                                else{
                                    $content .= $arm_action_content;
                                }
                                $content .= '</div></td>';
                            }
                        endif;
                        
                        $content .="</tr>";
                        if(!empty($atts['arm_member_panel'])){
                            $count = count($expand_cols_lbl) - 1;
                            $content .= '<tr class="arm_membership_expand_data" style="display: none;">';
                                $content .= '<td></td>';
                                $content .= '<td colspan="4">';
                                    $content .= '<div class="arm_expand_grid_section">';
                                        foreach($expand_cols_lbl as $key => $lbl){									
                                            $content .= '<div class="arm_expand_grid_col">
                                                <div class="arm_expand_grid_col_label">'.$lbl.'</div>
                                                <div class="arm_expand_grid_col_val">'.$expand_cols_val[$key].'</div>
                                            </div>';
                                        }
                                    $content .= '</div>';
                                $content .= '</td>';
                            $content .= '</tr>';
                        }
                    }
                }
                else{

                    if(!empty($atts['arm_member_panel']))
					{
						global $arm_common_lite;
						$arm_no_result_svg = $arm_common_lite->arm_no_result_svg($message_no_record);
                        $arm_center_cls = '';
					}
					else{
						$arm_no_result_svg = $message_no_record;
                        $arm_center_cls = 'center';
					}

                    $content .="<tr class='arm_current_membership_list_item arm_shortcode_grid_list_item' id='arm_current_membership_list_item_no_plan'>";
                    $next_column = $total_columns + 1;
                    $content .="<td colspan='" . esc_attr($next_column) . "' class='arm_no_plan'>
                    " . $arm_no_result_svg . "</td>";
                    $content .="</tr>";
                }

                $content .= "</table>";
                $content .= "</div>";
                
                $plan_pagination_label_final = $plan_pagination_label;
                $plan_pagination_type = 'current_membership';
                        if($is_paid_post)
                        {
                    $plan_pagination_type = 'paid_post_membership';
                    $plan_pagination_label_final = $post_pagination_label;
                }
                $membershipPaging = '';
                if($membership_count > $per_page){
                    $membershipPaging = $arm_global_settings->arm_get_paging_links($current_page, $membership_count, $per_page, $plan_pagination_type,$plan_pagination_label_final);
                }
                $content .= "<div class='arm_current_membership_paging_container'>$membershipPaging</div>";
                
                $next_column = $total_columns + 1;
                $content .= "</div>";
                $content .= "<input type='hidden' id='setup_id' name='setup_id' value='" . esc_attr($setup_id) . "'/>";
                $content .= "<input type='hidden' id='loader_img' name='loader_img' value='" . MEMBERSHIPLITE_IMAGES_URL . "/arm_loader.gif'/>";
                $content .= "<input type='hidden' id='arm_form_style_css' name='arm_lite_form_style_css' value='" . MEMBERSHIPLITE_URL . "/css/arm_form_style.css'/>";
                $content .= "<input type='hidden' id='arm_form_style_css' name='arm_form_style_css' value='" . MEMBERSHIP_URL . "/css/arm_form_style.css'/>";
                $content .= "<input type='hidden' id='angular_js' name='angular_js' value='" . MEMBERSHIPLITE_URL . "/materialize/arm_materialize.js'/>";
                $content .= "<input type='hidden' id='arm_font_awsome' name='arm_font_awsome' value='" . MEMBERSHIPLITE_URL . "/css/arm-font-awesome.css'/>";
                $content .= "<input type='hidden' id='arm_stripe_js' name='arm_stripe_js' value='https://js.stripe.com/v2/'/>";
                $content .= "<input type='hidden' id='arm_total_current_membership_columns' name='arm_total_current_membership_columns' value='" . esc_attr($next_column) . "'/>";
                $content .= "<input type='hidden' id='arm_cancel_subscription_message' name='arm_cancel_subscription_message' value='" . esc_attr($cancel_message) . "'/>";
                $arm_wp_nonce = wp_create_nonce( 'arm_wp_nonce' );
                $content .= '<input type="hidden" name="arm_wp_nonce" value="' . esc_attr($arm_wp_nonce) . '"/>';
                $content .='<input type="hidden" name="arm_wp_nonce_check" value="1">';
                foreach (array('title', 'membership_label', 'membership_value', 'display_renew_button', 'renew_css', 'renew_hover_css','renew_text','make_payment_text','display_cancel_button','cancel_css','cancel_hover_css','cancel_text','display_update_card_button','update_card_css','update_card_hover_css','update_card_text','setup_id','trial_active','cancel_message','message_no_record','per_page','arm_member_panel') as $k) {
                    $content .= '<input type="hidden" class="arm_membership_field_' . esc_attr($k) . '" name="' . esc_attr($k) . '" value="' . esc_attr($atts[$k]) . '">';
                }
                $content .= "</form></div>";
                $content .= "<div class='armclear'></div>";
                $content = apply_filters('arm_after_current_membership_shortcode_content', $content, $atts);
            }
            else {
                $default_login_form_id = $arm_member_forms->arm_get_default_form_id('login');
                return do_shortcode("[arm_form id='$default_login_form_id' is_referer='1']");
            }
            
            return do_shortcode($content);
        }

        function arm_close_account_form_style($set_id = '', $formRandomID = 0) {
            global $wp, $wpdb, $wp_roles, $current_user, $arm_errors, $ARMember, $arm_members_class, $arm_member_forms, $arm_global_settings;

            $frontfontstyle = $arm_global_settings->arm_get_front_font_style();
            $labelFontFamily = isset($frontfontstyle['frontOptions']['level_3_font']['font_family']) ? $frontfontstyle['frontOptions']['level_3_font']['font_family'] : 'Helvetica';
            $labelFontSize = isset($frontfontstyle['frontOptions']['level_3_font']['font_size']) ? $frontfontstyle['frontOptions']['level_3_font']['font_size'] : '14';
            $labelFontColor = (isset($frontfontstyle['frontOptions']['level_3_font']['font_color'])) ? $frontfontstyle['frontOptions']['level_3_font']['font_color'] : "";
            $labelFontBold = (isset($frontfontstyle['frontOptions']['level_3_font']['font_bold']) && $frontfontstyle['frontOptions']['level_3_font']['font_bold'] == '1') ? 1 : 0;
            $labelFontItalic = (isset($frontfontstyle['frontOptions']['level_3_font']['font_italic']) && $frontfontstyle['frontOptions']['level_3_font']['font_italic'] == '1') ? 1 : 0;
            $labelFontDecoration = (!empty($frontfontstyle['frontOptions']['level_3_font']['font_decoration'])) ? $frontfontstyle['frontOptions']['level_3_font']['font_decoration'] : '';

            $buttonFontFamily = isset($frontfontstyle['frontOptions']['button_font']['font_family']) ? $frontfontstyle['frontOptions']['button_font']['font_family'] : 'Helvetica';
            $buttonFontSize = isset($frontfontstyle['frontOptions']['button_font']['font_size']) ? $frontfontstyle['frontOptions']['button_font']['font_size'] : '14';
            $buttonFontColor = (isset($frontfontstyle['frontOptions']['button_font']['font_color'])) ? $frontfontstyle['frontOptions']['button_font']['font_color'] : "";
            $buttonFontBold = (isset($frontfontstyle['frontOptions']['button_font']['font_bold']) && $frontfontstyle['frontOptions']['button_font']['font_bold'] == '1') ? 1 : 0;
            $buttonFontItalic = (isset($frontfontstyle['frontOptions']['button_font']['font_italic']) && $frontfontstyle['frontOptions']['button_font']['font_italic'] == '1') ? 1 : 0;
            $buttonFontDecoration = (!empty($frontfontstyle['frontOptions']['button_font']['font_decoration'])) ? $frontfontstyle['frontOptions']['button_font']['font_decoration'] : '';

            $form_settings = array();
            if (isset($set_id) && $set_id != '') {
                $setform_settings = $wpdb->get_row( $wpdb->prepare("SELECT `arm_form_id`, `arm_form_type`, `arm_form_settings` FROM `" . $ARMember->tbl_arm_forms . "` WHERE `arm_form_id` = %d AND `arm_form_type`=%s ORDER BY arm_form_id DESC LIMIT 1",$set_id,'login' ));//phpcs:ignore --Reason $ARMember->tbl_arm_forms is a table name
                $set_style_option = arm_maybe_unserialize($setform_settings->arm_form_settings);
                if (isset($set_style_option['style'])) {
                    $form_settings['style'] = $set_style_option['style'];
                }
                if (isset($set_style_option['custom_css'])) {
                    $form_settings['custom_css'] = $set_style_option['custom_css'];
                }
                $form_css = $arm_member_forms->arm_ajax_generate_form_styles('close_account', $form_settings);
            } else {
                // Get Default style 
                $form_settings['style'] = $arm_member_forms->arm_default_form_style_login();
                $form_css = $arm_member_forms->arm_ajax_generate_form_styles('close_account', $form_settings);
            }
            $caFormStyle = '';
            if (!empty($frontfontstyle['google_font_url'])) {
                $caFormStyle .= '<link id="google-font" rel="stylesheet" type="text/css" href="' . $frontfontstyle['google_font_url'] . '" />'; //phpcs:ignore
            }
            $closeAccountcontainer = ".arm_form_close_account";
            $caFormStyle .= "<style type='text/css'>
				/*$closeAccountcontainer .arm_close_account_message,
				$closeAccountcontainer .arm-df__form-control,
				$closeAccountcontainer .arm-df__form-field-wrap,
				$closeAccountcontainer .arm-df__form-field-wrap input{
					{$frontfontstyle['frontOptions']['level_3_font']['font']}
				}
				$closeAccountcontainer .arm_close_account_btn{
					{$frontfontstyle['frontOptions']['button_font']['font']}
				}*/
                {$form_css['arm_css']}
			</style>";
            return $caFormStyle;
        }

        function arm_close_account_form_action() {
            global $wp, $wpdb, $current_user, $current_site, $arm_errors, $ARMember, $arm_members_class, $arm_global_settings, $arm_email_settings, $arm_members_activity, $arm_subscription_plans;
            $posted_data = array_map( array( $ARMember, 'arm_recursive_sanitize_data' ), $_POST );//phpcs:ignore
            $user = wp_get_current_user();
            $arm_capabilities = '';
	    
            $common_message = $arm_global_settings->common_message;
            $common_message = apply_filters('arm_modify_common_message_settings_externally', $common_message);
	    
            $ARMember->arm_check_user_cap($arm_capabilities,0,1);//phpcs:ignore --Reason:Verifying nonce
            if (isset($posted_data['arm_action'])) {
                do_action('arm_before_close_account_form_action', $posted_data, $user);
                if (isset($posted_data['pass'])) {
                    if ($user && wp_check_password($posted_data['pass'], $user->data->user_pass, $user->ID)) {
                        arm_set_member_status($user->ID, 2, 1);
                        $plan_ids = arm_get_user_meta($user->ID, 'arm_user_plan_ids', true);
                        $stop_future_plan_ids = arm_get_user_meta($user->ID, 'arm_user_future_plan_ids', true);
                        $defaultPlanData = $arm_subscription_plans->arm_default_plan_array();
                        
                        if(!empty($stop_future_plan_ids) && is_array($stop_future_plan_ids)){
                            foreach($stop_future_plan_ids as $stop_future_plan_id){
                                $arm_subscription_plans->arm_add_membership_history($user->ID, $stop_future_plan_id, 'cancel_subscription', array(), 'terminate');
                                arm_delete_user_meta($user->ID, 'arm_user_plan_' . $stop_future_plan_id);
                            }
                            arm_delete_user_meta($user->ID, 'arm_user_future_plan_ids');
                        }

                        if (!empty($plan_ids) && is_array($plan_ids)) {
                            
                            foreach ($plan_ids as $plan_id) {
                                $planData = arm_get_user_meta($user->ID, 'arm_user_plan_' . $plan_id, true);
                                $userPlanDatameta = !empty($planData) ? $planData : array();
                                $planData = shortcode_atts($defaultPlanData, $userPlanDatameta);
                                $plan_detail = $planData['arm_current_plan_detail'];
                                $planData['arm_cencelled_plan'] = 'yes';
                                arm_update_user_meta($user->ID, 'arm_user_plan_' . $plan_id, $planData);
                                if (!empty($plan_detail)) {
                                    $planObj = new ARM_Plan(0);
                                    $planObj->init((object) $plan_detail);
                                } else {
                                    $planObj = new ARM_Plan($plan_id);
                                }
                                if ($planObj->exists() && $planObj->is_recurring()) {
                                    do_action('arm_cancel_subscription_gateway_action', $user->ID, $planObj->ID);
                                }
                                $arm_subscription_plans->arm_add_membership_history($user->ID, $planObj->ID, 'cancel_subscription', array(), 'close_account');
                                do_action('arm_cancel_subscription', $user->ID, $planObj->ID);
                                $arm_subscription_plans->arm_clear_user_plan_detail($user->ID, $planObj->ID);
                            }
                        }
                        do_action('arm_after_close_account', $user->ID, $user);
                        global $arm_manage_communication;
                        $args = array('plan_id' => 0, 'user_id' => $user->ID, 'action' => 'on_close_account');
                        $arm_manage_communication->arm_user_plan_status_action_mail($args);
                        wp_cache_delete($user->ID, 'users');
                        wp_cache_delete($user->user_login, 'userlogins');

                        $res_var = wp_delete_user($user->ID, 1);

                        wp_logout();
                        
                        $home_url = ARM_HOME_URL;
                        $home_url = apply_filters('arm_modify_close_account_redirect_url', $home_url);
                        
                        $response = array('type' => 'success', 'msg' => esc_html__('Your account is closed successfully.', 'ARMember'), 'url' => $home_url);
                    } else {
                        $err_msg = $common_message['arm_invalid_password_close_account'];
                        $all_errors = (!empty($err_msg)) ? $err_msg : esc_html__('Your current password is invalid.', 'ARMember');
                        $response = array('type' => 'error', 'msg' =>$all_errors);//phpcs:ignore
                    }
                }
                do_action('arm_after_close_account_form_action', $posted_data, $user);
            }
            echo json_encode($response);
            die();
        }

        /**
         * Add Shortcode Button in TinyMCE Editor.
         */
        function arm_insert_shortcode_button($content) {
            /* if (!in_array(basename( sanitize_text_field( $_SERVER['PHP_SELF'] ) ), array('post.php', 'page.php', 'post-new.php', 'page-new.php'))) {
              return;
              } */

            $allowed_pages_for_media_button = apply_filters(
                'arm_allowed_pages_for_media_buttons',
                array( 'post.php', 'post-new.php' ),
                $content
            );

            if (!in_array(basename( sanitize_text_field( $_SERVER['PHP_SELF'] ) ), $allowed_pages_for_media_button)) {//phpcs:ignore
                return;
            }

            if( !isset($post_type) ){
                $post_type = '';
            }

            if (basename( sanitize_text_field( $_SERVER['PHP_SELF'] ) ) == 'post.php') {//phpcs:ignore
                $post_id = isset($_REQUEST['post']) ? intval( $_REQUEST['post'] ) : ''; //phpcs:ignore
                $post_type = get_post_type($post_id);
            }
            if (basename( sanitize_text_field( $_SERVER['PHP_SELF'] ) ) == 'post-new.php') {//phpcs:ignore
                if (isset($_REQUEST['post_type'])) { //phpcs:ignore
                    $post_type = isset($_REQUEST['post_type']) ? sanitize_text_field( $_REQUEST['post_type'] ) : 'post'; //phpcs:ignore
                } else {
                    $post_type = 'post';
                }
            }


            if( '' == $post_type ){
                $post_type = apply_filters( 'arm_allowed_post_type_for_external_editors', $post_type, $content );
            }
            
            $allowed_post_types = apply_filters(
                'arm_display_shortcode_buttons_on_tinymce',
                array( 'post', 'page' ),
                $content
            );

            if (!in_array($post_type, $allowed_post_types)) {
                return;
            }
            if(isset($_REQUEST["action"]) && $_REQUEST["action"]=='elementor') { //phpcs:ignore
                if(!wp_script_is( "jquery", "enqueued" )) {
                    wp_enqueue_script('jquery');
                }
                if(!wp_script_is( "arm_tinymce", "enqueued" )) {
                    wp_enqueue_script('arm_tinymce', MEMBERSHIP_URL . '/js/arm_tinymce_member.js', array('jquery'), MEMBERSHIP_VERSION,false); 
                }
                if(!wp_script_is( "arm_bpopup", "enqueued" )) {
                    wp_enqueue_script('arm_bpopup', MEMBERSHIPLITE_URL . '/js/jquery.bpopup.min.js', array('jquery'), MEMBERSHIP_VERSION, false);
                }
                if(!wp_script_is("arm_t_chosen_jq_min", "enqueued")) {
                    wp_enqueue_script('arm_t_chosen_jq_min', MEMBERSHIPLITE_URL . '/js/chosen.jquery.min.js', array('jquery'), MEMBERSHIP_VERSION,false);
                }
                if(!wp_script_is("arm_colpick-js", "enqueued")) {
                    wp_enqueue_script('arm_colpick-js', MEMBERSHIPLITE_URL . '/js/colpick.min.js', array('jquery'), MEMBERSHIP_VERSION,false);
                }
                /*
                if(!wp_script_is("arm_icheck-js", "enqueued")) {
                    //wp_enqueue_script('arm_icheck-js', MEMBERSHIP_URL . '/js/icheck.js', array('jquery'), MEMBERSHIP_VERSION);
                }
                */
                if(!wp_style_is("arm_lite_tinymce","enqueued")){
                    wp_enqueue_style('arm_lite_tinymce', MEMBERSHIPLITE_URL . '/css/arm_tinymce.css', array(), MEMBERSHIP_VERSION);    
                }
                if(!wp_style_is( "arm_tinymce", "enqueued" )) {
                    wp_enqueue_style('arm_tinymce', MEMBERSHIP_URL . '/css/arm_tinymce.css', array(), MEMBERSHIP_VERSION);    
                }
                if(!wp_style_is( "arm_chosen_selectbox", "enqueued" )) {
                    wp_enqueue_style('arm_chosen_selectbox', MEMBERSHIPLITE_URL . '/css/chosen.css', array(), MEMBERSHIP_VERSION);
                }
                if(!wp_style_is( "arm_colpick-css", "enqueued" )) {
                    wp_enqueue_style('arm_colpick-css', MEMBERSHIPLITE_URL . '/css/colpick.css', array(), MEMBERSHIP_VERSION);
                }
                if(!wp_style_is( "arm-font-awesome", "enqueued" )) {
                    wp_enqueue_style('arm-font-awesome', MEMBERSHIPLITE_URL . '/css/arm-font-awesome.css', array(), MEMBERSHIP_VERSION);
                }

                $internal_style_for_elementor = "
                    .arm_shortcode_options_popup_wrapper .arm_shortcode_options_container .arm_selectbox dt {
                        box-sizing: content-box;
                    }
                    .arm_shortcode_options_popup_wrapper.arm_normal_wrapper input:not([type='button']), .arm_shortcode_options_popup_wrapper input:not([type='button']), .arm_shortcode_options_popup_wrapper.arm_normal_wrapper select, .arm_shortcode_options_popup_wrapper select{
                        box-sizing: content-box;
                        width: 280px;
                    }
                    .arm_member_transaction_fields .arm_member_transaction_field_list input[type='text'],
                    .arm_member_current_membership_fields .arm_member_current_membership_field_list input[type='text'] {
                        box-sizing: border-box;
                    }
                    .arm_shortcode_popup_btn_wrapper {
                        margin: 0 0 5px 0;
                    }
                ";
                wp_add_inline_style( 'arm_tinymce', $internal_style_for_elementor );
                add_action('wp_footer', array($this, 'arm_insert_shortcode_popup'));
            }
            
            ?>
            <div class="arm_shortcode_popup_btn_wrapper">
                <span class="arm_logo_btn"></span>
                <span class="arm_spacer"></span>
                <input type="hidden" class="arm_tinymce_editor_id" id="arm_tinymce_editor_id-<?php echo esc_attr($content); ?>" value="false" />
                <a class="arm_shortcode_popup_link arm_form_shortcode_popup_link" data-editor-id="<?php echo esc_attr($content); ?>" onclick="arm_open_form_shortcode_popup();" href="javascript:void(0)"><?php esc_html_e('MEMBERSHIP SHORTCODES', 'ARMember'); ?></a>
                <span class="arm_spacer"></span>
                <a class="arm_shortcode_popup_link arm_restriction_shortcode_popup_link" data-editor-id="<?php echo esc_attr($content); ?>" onclick="arm_open_restriction_shortcode_popup();" href="javascript:void(0)"><?php esc_html_e('RESTRICT CONTENT', 'ARMember'); ?></a>
            </div>
            <?php
        }

        /**
         * TinyMCE Editor Popup Window Content
         */
        function arm_insert_shortcode_popup() {
           
            $arm_allowed_pages_for_shortcode_popup = apply_filters(
                'arm_allowed_pages_for_shortcode_popup',
                array('post.php', 'page.php', 'post-new.php', 'page-new.php')
            );

            if ( !in_array( basename( sanitize_text_field( $_SERVER['PHP_SELF'] ) ), $arm_allowed_pages_for_shortcode_popup ) ) {//phpcs:ignore
                return;
            }

            if (file_exists(MEMBERSHIP_VIEWS_DIR . '/arm_tinymce_options_shortcodes.php')) {
                require ( MEMBERSHIP_VIEWS_DIR . '/arm_tinymce_options_shortcodes.php');
            }

        }

        /**
         * Add Button in TinyMCE Editor.
         */
        function arm_add_tinymce_styles() {

            $arm_enqueue_shortcode_styles = apply_filters(
                'arm_enqueue_shortcode_styles',
                array('post.php', 'page.php', 'post-new.php', 'page-new.php')
            );

            if (!in_array(basename( sanitize_text_field( $_SERVER['PHP_SELF'] ) ), $arm_enqueue_shortcode_styles)) {//phpcs:ignore
                return;
            }
            wp_enqueue_script('jquery');
            wp_enqueue_script('arm_bpopup', MEMBERSHIPLITE_URL . '/js/jquery.bpopup.min.js', array('jquery'), MEMBERSHIP_VERSION, false);
            //wp_enqueue_script('arm_icheck-js', MEMBERSHIP_URL . '/js/icheck.js', array('jquery'), MEMBERSHIP_VERSION);
            wp_enqueue_script('arm_tinymce', MEMBERSHIP_URL . '/js/arm_tinymce_member.js', array('jquery'), MEMBERSHIP_VERSION, false);
            wp_enqueue_script('arm_colpick-js', MEMBERSHIPLITE_URL . '/js/colpick.min.js', array('jquery'), MEMBERSHIP_VERSION, false);
            wp_enqueue_script('arm_t_chosen_jq_min', MEMBERSHIPLITE_URL . '/js/chosen.jquery.min.js', array('jquery'), MEMBERSHIP_VERSION, false);

            wp_enqueue_style('arm-font-awesome', MEMBERSHIPLITE_URL . '/css/arm-font-awesome.css', array(), MEMBERSHIP_VERSION);
            if(!wp_style_is("arm_lite_tinymce","enqueued")){
                wp_enqueue_style('arm_lite_tinymce', MEMBERSHIPLITE_URL . '/css/arm_tinymce.css', array(), MEMBERSHIP_VERSION);    
            }
            wp_enqueue_style('arm_tinymce', MEMBERSHIP_URL . '/css/arm_tinymce.css', array(), MEMBERSHIP_VERSION);
            wp_enqueue_style('arm_colpick-css', MEMBERSHIPLITE_URL . '/css/colpick.css', array(), MEMBERSHIP_VERSION);
            wp_enqueue_style('arm_chosen_selectbox', MEMBERSHIPLITE_URL . '/css/chosen.css', array(), MEMBERSHIP_VERSION);
        }

        function arm_editor_mce_buttons($buttons) {
            global $wp, $wpdb, $ARMember, $pagenow, $arm_slugs;
            if (isset($_REQUEST['page']) && in_array($_REQUEST['page'], (array) $arm_slugs)) { //phpcs:ignore
                $buttons = (!empty($buttons)) ? $buttons : array();
                $boldKey = array_search('bold', $buttons);
                $italicKey = array_search('italic', $buttons);
                unset($buttons[$boldKey]);
                unset($buttons[$italicKey]);
                $armMceButtons = array(
                    'fontselect',
                    'fontsizeselect',
                    'forecolor',
                    'bold',
                    'italic',
                    'underline',
                );
                $buttons = array_merge($armMceButtons, $buttons);
            }
            return $buttons;
        }

        function arm_editor_mce_buttons_2($buttons) {
            global $wp, $wpdb, $ARMember, $pagenow, $arm_slugs;
            if (isset($_REQUEST['page']) && in_array($_REQUEST['page'], (array) $arm_slugs)) { //phpcs:ignore
                $forecolorKey = array_search('forecolor', $buttons);
                $underlineKey = array_search('underline', $buttons);
                unset($buttons[$forecolorKey]);
                unset($buttons[$underlineKey]);
            }
            return $buttons;
        }

        function arm_editor_font_sizes($initArray) {
            global $wp, $wpdb, $ARMember, $pagenow, $arm_slugs, $arm_member_forms;
            if (isset($_REQUEST['page']) && in_array($_REQUEST['page'], (array) $arm_slugs)) { //phpcs:ignore
                $armFontFamily = $armFontSizes = "";
                for ($i = 8; $i <= 40; $i++) {
                    $armFontSizes .= "{$i}px ";
                }
                $initArray['fontsize_formats'] = trim($armFontSizes, " ");
                /**
                 * Font-Family List
                 */
                $allFonts = array('Arial', 'Helvetica', 'sans-serif', 'Lucida Grande', 'Lucida Sans Unicode', 'Tahoma', 'Times New Roman', 'Courier New', 'Verdana', 'Geneva', 'Courier', 'Monospace', 'Times', 'Open Sans Semibold', 'Open Sans Bold');
                /* $g_fonts = $arm_member_forms->arm_google_fonts_list();
                  $allFonts = array_merge($allFonts, $g_fonts); */
                foreach ($allFonts as $font) {
                    $armFontFamily .= $font . '=' . $font . ';';
                }
                $initArray['font_formats'] = trim($armFontFamily, " ");
            }
            return $initArray;
        }

        function arm_conditional_redirection_shortcode_func($atts, $content) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            /* ====================/.Begin Set Shortcode Attributes./==================== */
            global $wp, $wpdb, $ARMember, $arm_case_types, $post, $current_user;
            if (current_user_can('administrator')) {
                return;
            }
            $atts = shortcode_atts(array(
                'condition' => 'equals',
                'redirect_to' => ARM_HOME_URL,
                'plans' => '',
            ), $atts);
            $atts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $atts ); //phpcs:ignore

            if ($atts['plans'] == '' || empty($atts['plans']))
                return;

            $condition = (isset($atts['condition']) && $atts['condition'] != '') ? $atts['condition'] : 'equals';
            $plans_array = explode(",", $atts['plans']);
            $redirect_to = (isset($atts['redirect_to']) && $atts['redirect_to'] != '') ? $atts['redirect_to'] : ARM_HOME_URL;


            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                $user_plan_id = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                $user_plan_id = !empty($user_plan_id) ? $user_plan_id : array();
                $return_array = array_intersect($user_plan_id, $plans_array);
                if (in_array($condition, array('equals', 'having'))) {
                    if (in_array('not_logged_in', $plans_array) || empty($return_array))
                        return;
                }
                else {
                    if (!in_array('not_logged_in', $plans_array) && !empty($return_array))
                        return;
                }
            }
            else {
                if (in_array($condition, array('equals', 'having'))) {
                    if (!in_array('not_logged_in', $plans_array))
                        return;
                }
                else {
                    return;
                }
            }
            if (MEMBERSHIP_DEBUG_LOG == true) {
                if (MEMBERSHIP_DEBUG_LOG_TYPE != "ARM_ADMIN_PANEL") {
                    $arm_case_types['shortcode']['protected'] = true;
                    $arm_case_types['shortcode']['type'] = 'redirect';
                    $arm_case_types['shortcode']['message'] = @$post->post_type . ' ' . esc_html__("is protected by admin using conditional redirect shortcode", 'ARMember');
                    $ARMember->arm_debug_response_log('arm_conditional_redirection_shortcode_func', $arm_case_types, array(), $wpdb->last_query);
                }
            }
            @header("HTTP/1.1 301 Moved Permanently");
            wp_redirect($redirect_to);
        }

        function arm_conditional_redirection_by_user_role_shortcode_func($atts, $content) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            /* ====================/.Begin Set Shortcode Attributes./==================== */
            global $wp, $wpdb, $ARMember, $arm_case_types, $post, $current_user;
            if (current_user_can('administrator')) {
                return;
            }
            $atts = shortcode_atts(array(
                'condition' => 'having',
                'redirect_to' => ARM_HOME_URL,
                'roles' => '',
            ), $atts);
            $atts = array_map( array( $ARMember, 'arm_recursive_sanitize_data_extend_only_kses'), $atts ); //phpcs:ignore

            if ($atts['roles'] == '' || empty($atts['roles']))
                return;

            $condition = (isset($atts['condition']) && $atts['condition'] != '') ? $atts['condition'] : 'having';
            $roles_array = explode(",", $atts['roles']);
            $redirect_to = (isset($atts['redirect_to']) && $atts['redirect_to'] != '') ? $atts['redirect_to'] : ARM_HOME_URL;


            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                $user_info = get_userdata($user_id);
                $user_roles = $user_info->roles;
                $return_array = array_intersect($user_roles, $roles_array);
                if (in_array($condition, array('equals', 'having'))) {
                    if (count($return_array) == 0) {
                        return;
                    }
                } else if (in_array($condition, array('notequals', 'nothaving'))) {
                    if (count($return_array) > 0) {
                        return;
                    }
                } else {
                    return;
                }
            } else {
                return;
            }

            @header("HTTP/1.1 301 Moved Permanently");
            wp_redirect($redirect_to);
        }

        function arm_username_func() {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            $return_content = '';
            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                $user_data = wp_get_current_user($user_id);
                $return_content = $user_data->data->user_login;
            }

            return $return_content;
        }

        function arm_userid_func() {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            $return_content = '';
            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                $return_content = $user_id;
            }

            return $return_content;
        }

        function arm_displayname_func() {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
           
            $return_content = '';

            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                $user_data = wp_get_current_user($user_id);
                $return_content = $user_data->data->display_name;
            }
            return $return_content;
        }

        function arm_avatar_func() {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            $avatar = '';

            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                $user_data = wp_get_current_user($user_id);
                $user_email = $user_data->data->user_email;

                $avatar = get_avatar($user_email);
            }
            return $avatar;
        }

        function arm_firstname_lastname_func() {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            
            $return_content = '';
            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                $return_content = arm_get_user_meta($user_id, 'first_name', true) . " " . arm_get_user_meta($user_id, 'last_name', true);
            }
            return $return_content;
        }
        function arm_user_plan_func() {
            global $ARMember, $arm_gift_version;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            $user_current_plan = '';
            $user_current_plan_arr = array();
            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                $all_plans_ids = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                $user_posts = arm_get_user_meta($user_id, 'arm_user_post_ids', true);
                if(!empty($all_plans_ids) && !empty($user_posts))
                {
                    foreach ($all_plans_ids as $user_plans_key => $user_plans_val) {
                        if(!empty($user_posts)){
                            foreach ($user_posts as $user_post_key => $user_post_val) {
                                if($user_post_key==$user_plans_val){
                                    unset($all_plans_ids[$user_plans_key]);
                                }
                            }
                        }
                    }
                }
                if( !empty($arm_gift_version) )
                {
                    $user_gifts = arm_get_user_meta($user_id, 'arm_user_gift_ids', true);
                    if(!empty($all_plans_ids) && !empty($user_gifts))
                    {
                        foreach ($all_plans_ids as $user_plans_key => $user_plans_val) {
                            if(!empty($user_gifts)){
                                foreach ($user_gifts as $user_gift_key => $user_gift_val) {
                                    if($user_gift_val==$user_plans_val){
                                        unset($all_plans_ids[$user_plans_key]);
                                    }
                                }
                            }
                        }
                    }
                }
                if( ! empty($all_plans_ids)) {
                    foreach ($all_plans_ids as $single_plans_id) {
                        $single_plan_details = arm_get_user_meta($user_id, 'arm_user_plan_' . $single_plans_id, true);
                        if( ! empty($single_plan_details) && isset($single_plan_details['arm_current_plan_detail']['arm_subscription_plan_name']) && $single_plan_details['arm_current_plan_detail']['arm_subscription_plan_name'] != "" ) {
                            $plan_name = $single_plan_details['arm_current_plan_detail']['arm_subscription_plan_name'];
                            $user_current_plan_arr[] = "<span class='arm_plan_". strtolower(str_replace(" ", "_", $plan_name))."' >" . $plan_name . "</span>";
                        }
                    }
                }
            }
            if( ! empty($user_current_plan_arr) ) {
                $user_current_plan = implode("<span class='arm_plan_divider'>, </span>", $user_current_plan_arr);
            }
            return $user_current_plan;
        }

        function arm_usermeta_func($atts, $content, $tag) {
            global $ARMember, $arm_member_forms,$arm_pay_per_post_feature,$arm_subscription_plans, $arm_check_dbFormFields;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            $defaultPlanData = $arm_subscription_plans->arm_default_plan_array();

            global $ARMember, $arm_global_settings;
            $return_content = '';
            $user_id = 0;
            if( isset($atts['id']) && $atts['id'] != '' && $atts['id'] > 0){
                $user_id = $atts['id'];
            } else if(is_user_logged_in()) {
                $user_id = get_current_user_id();
            }

            if (isset($atts['meta']) && $atts['meta'] != "") {
                $user_object = get_user_by('ID',$user_id);
                $meta_name = $atts['meta'];
                
                switch($meta_name){
                    case 'user_login':
                    case 'user_email':
                    case 'display_name':
                    case 'user_nicename':
                    case 'user_url':
                        if ( $meta_name == 'user_email' ) {
                            $return_content = "<a class='arm_user_url' href='" . esc_url( 'mailto:' . $user_object->data->$meta_name ) . "'>" . esc_html( $user_object->data->$meta_name ) . "</a>";
                        }
                        else if ( 'user_url' == $meta_name ) {
                            if ( ! empty( $user_object->data->$meta_name ) ) {
                                $return_content = "<a class='arm_user_url' href='" . esc_url( $user_object->data->$meta_name ) . "' target='_blank'>" . esc_html( $user_object->data->$meta_name ) . "</a>";
                            }
                            else {
                                $return_content = "";
                            }
                        }
                        else {
                            $return_content = esc_html( $user_object->data->$meta_name );
                        }
                        break;
                    case 'avatar':
                        $return_content = get_avatar($user_object ->user_email);
                        break;
                    case 'profile_cover':
                        $return_content = arm_get_user_meta($user_id, $meta_name, true);
                        if ($return_content != '') {
                            $exp_val = explode("/", $return_content);
                            $filename = $exp_val[count($exp_val) - 1];
                            $file_extension = explode('.', $filename);
                            $file_ext = $file_extension[count($file_extension) - 1];
                            if (in_array($file_ext, array('jpg', 'jpeg', 'jpe', 'png', 'bmp', 'tif', 'tiff', 'JPG', 'JPEG', 'JPE', 'PNG', 'BMP', 'TIF', 'TIFF'))) {
                                $fileUrl = $return_content;
                            } else {
                                $fileUrl = MEMBERSHIPLITE_IMAGES_URL . '/file_icon.svg';
                            }


                            if (preg_match("@^http@", $return_content)) {
                                $temp_data = explode("://", $return_content);
                                $return_content = '//' . $temp_data[1];
                            }

                            if (file_exists(strstr($return_content, "//"))) {
                                $return_content = strstr($return_content, "//");
                            }

                            if(!empty($return_content))
                            {
                                $return_content = '<div class="arm_old_uploaded_file arm_shortcode_image"><a href="' . esc_url($return_content) . '" target="__blank"><img alt="" src="' . esc_attr($fileUrl) . '" width="100px"/></a></div>';
                            }
                        }
                        break;
                        case 'arm_profile_membership_plan':
                            $arm_user_plan_ids = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                            if(is_array($arm_user_plan_ids))
                            {
                                if($arm_pay_per_post_feature->isPayPerPostFeature)
                                {
                                    $arm_user_post_ids = arm_get_user_meta($user_id, 'arm_user_post_ids', true);
                                    foreach($arm_user_plan_ids as $arm_plan_key => $arm_plan_val)
                                    {
                                        if(isset($arm_user_post_ids[$arm_plan_val]) && in_array($arm_user_post_ids[$arm_plan_val], $arm_user_post_ids))
                                        {
                                            unset($arm_user_plan_ids[$arm_plan_key]);
                                        }
                                    }
                                }
                                $arm_membership_plan_name = '';
                                foreach ($arm_user_plan_ids as $arm_user_plan_id) {
                                    $planData = arm_get_user_meta($user_id, 'arm_user_plan_' . $arm_user_plan_id, true);
                                    $userPlanDatameta = !empty($planData) ? $planData : array();
                                    $planData = shortcode_atts($defaultPlanData, $userPlanDatameta);
                                    $plan_detail = $planData['arm_current_plan_detail'];
                                    if(isset($plan_detail['arm_subscription_plan_name'])){
                                        $plan_detail['arm_subscription_plan_name'] = apply_filters('arm_modify_membership_plan_name_external',$plan_detail['arm_subscription_plan_name'],$arm_user_plan_id);
                                    }
    
                                    if(empty($arm_membership_plan_name))
                                    {
                                        if(isset($plan_detail['arm_subscription_plan_name'])) {
                                            $arm_membership_plan_name .= $plan_detail['arm_subscription_plan_name'];
                                        }
                                    }
                                    else
                                    {
                                        if(isset($plan_detail['arm_subscription_plan_name']))
                                        {
                                            $arm_membership_plan_name .= ',&nbsp;&nbsp;'.$plan_detail['arm_subscription_plan_name'];
                                        }
                                    }
                                }
                                $return_content = $arm_membership_plan_name;
                            }
    
                            break;
                        case 'arm_profile_membership_plan_expiry_date':
                            $arm_user_plan_ids = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                            $date_format = $arm_global_settings->arm_get_wp_date_format();
                            if(is_array($arm_user_plan_ids))
                            {
                                if($arm_pay_per_post_feature->isPayPerPostFeature)
                                {
                                    $arm_user_post_ids = arm_get_user_meta($user_id, 'arm_user_post_ids', true);
                                    foreach($arm_user_plan_ids as $arm_plan_key => $arm_plan_val)
                                    {
                                        if(isset($arm_user_post_ids[$arm_plan_val]) && in_array($arm_user_post_ids[$arm_plan_val], $arm_user_post_ids))
                                        {
                                            unset($arm_user_plan_ids[$arm_plan_key]);
                                        }
                                    }
                                }
    
                                $arm_expire_plan = '';
                                foreach ($arm_user_plan_ids as $arm_user_plan_id) {
                                    $planData = arm_get_user_meta($user_id, 'arm_user_plan_' . $arm_user_plan_id, true);
                                    $userPlanDatameta = !empty($planData) ? $planData : array();
                                    $planData = shortcode_atts($defaultPlanData, $userPlanDatameta);
                                    $plan_detail = $planData['arm_current_plan_detail'];
                                    
                                    if(empty($arm_expire_plan))
                                    {
                                        if($plan_detail['arm_subscription_plan_type'] == 'paid_finite' || ($plan_detail['arm_subscription_plan_type'] == 'recurring' && !empty($planData['arm_expire_plan']) ) )
                                        {
                                            $arm_expire_plan .= date_i18n($date_format, $planData['arm_expire_plan']);
                                        }
                                        else
                                        {
                                            $arm_expire_plan .= esc_html__('Never','ARMember');
                                        }
                                        
                                    }
                                    else
                                    {
                                        $arm_expire_plan .= ',&nbsp;&nbsp;';
    
                                        if(( !empty($plan_detail['arm_subscription_plan_type']) && $plan_detail['arm_subscription_plan_type'] == 'paid_finite') || (!empty($plan_detail['arm_subscription_plan_type']) && $plan_detail['arm_subscription_plan_type'] == 'recurring' && !empty($planData['arm_expire_plan']) ))
                                        {
                                            $arm_expire_plan .= date_i18n($date_format, $planData['arm_expire_plan']);
                                        }
                                        else
                                        {
                                            $arm_expire_plan .= esc_html__('Never','ARMember');
                                        }
                                    }
                                }
                                $return_content = $arm_expire_plan;
    
                            }
                            break;
                            case 'arm_profile_membership_plan_renew_date':
                                $arm_user_plan_ids = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                            $date_format = $arm_global_settings->arm_get_wp_date_format();
                            if(is_array($arm_user_plan_ids))
                            {
                                if($arm_pay_per_post_feature->isPayPerPostFeature)
                                {
                                    $arm_user_post_ids = arm_get_user_meta($user_id, 'arm_user_post_ids', true);
                                    foreach($arm_user_plan_ids as $arm_plan_key => $arm_plan_val)
                                    {
                                        if(isset($arm_user_post_ids[$arm_plan_val]) && in_array($arm_user_post_ids[$arm_plan_val], $arm_user_post_ids))
                                        {
                                            unset($arm_user_plan_ids[$arm_plan_key]);
                                        }
                                        
                                    }
                                }
    
                                $arm_renew_plan = '';
                                foreach ($arm_user_plan_ids as $arm_user_plan_id) {
                                    $planData = arm_get_user_meta($user_id, 'arm_user_plan_' . $arm_user_plan_id, true);
                                    $userPlanDatameta = !empty($planData) ? $planData : array();
                                    $planData = shortcode_atts($defaultPlanData, $userPlanDatameta);
                                    $plan_detail = $planData['arm_current_plan_detail'];
    
                                    if(empty($arm_renew_plan))
                                    {
                                        if(!empty($plan_detail['arm_subscription_plan_type']) && $plan_detail['arm_subscription_plan_type'] == 'recurring')
                                        {
                                            $arm_renew_plan .= date_i18n($date_format, $planData['arm_next_due_payment']);
                                        }
                                        else
                                        {
                                            $arm_renew_plan .= esc_html__('Never','ARMember');
                                        }
                                    }
                                    else
                                    {
                                        $arm_renew_plan .= ',&nbsp;&nbsp;';
    
                                        if(!empty($plan_detail['arm_subscription_plan_type']) && $plan_detail['arm_subscription_plan_type'] == 'recurring')
                                        {
                                            $arm_renew_plan .= date_i18n($date_format, $planData['arm_next_due_payment']);
                                        }
                                        else
                                        {
                                            $arm_renew_plan .= esc_html__('Never','ARMember');
                                        }   
                                    }
                                }
                                $return_content = $arm_renew_plan;
    
                            }
                            break;
                    default:
                        $return_content = arm_get_user_meta($user_id, $meta_name, true);
                        $arm_form_id_field_option_check = 0;
                        $arm_form_id_field_cap_check = false;
                        $arm_filed_options=$arm_member_forms->arm_get_field_option_by_meta($meta_name, $arm_form_id_field_option_check, $arm_form_id_field_cap_check);
                        
                        if(empty($arm_filed_options))
                        {
                            if(empty($arm_check_dbFormFields))
                            {
                                $presetFormFields = get_option('arm_preset_form_fields', '');
                                $arm_check_dbFormFields = arm_maybe_unserialize($presetFormFields);
                            }
                            if ( !empty( $arm_check_dbFormFields['other'][ $meta_name ] ) ) {
                                $arm_filed_options = $arm_check_dbFormFields['other'][ $meta_name ];
                            } elseif ( !empty( $arm_check_dbFormFields['default'][ $meta_name ] ) ) {
                                $arm_filed_options = $arm_check_dbFormFields['default'][ $meta_name ];
                            } else {
			    	$arm_filed_options = array();
			    }
                        }
                        
                        $arm_field_type=(isset($arm_filed_options['type']) && !empty($arm_filed_options['type']))? $arm_filed_options['type']:'';
                        if($arm_field_type=='file'){
                            if ($return_content != '') {
                                $exp_val = explode("/", $return_content);
                                $filename = $exp_val[count($exp_val) - 1];
                                $file_extension = explode('.', $filename);
                                $file_ext = $file_extension[count($file_extension) - 1];
                                if (in_array($file_ext, array('jpg', 'jpeg', 'jpe', 'png', 'bmp', 'tif', 'tiff', 'JPG', 'JPEG', 'JPE', 'PNG', 'BMP', 'TIF', 'TIFF'))) {
                                    $fileUrl = $return_content;
                                } else {
                                    $fileUrl = MEMBERSHIPLITE_IMAGES_URL . '/file_icon.svg';
                                }


                                if (preg_match("@^http@", $return_content)) {
                                    $temp_data = explode("://", $return_content);
                                    $return_content = '//' . $temp_data[1];
                                }

                                if (file_exists(strstr($return_content, "//"))) {
                                    $return_content = strstr($return_content, "//");
                                }

                                $file_urls = explode(',',$return_content);


                                if(is_array($file_urls) && !empty($file_urls) && $file_urls > 1)
                                {
                                    $imgcontent = '';
                                    foreach($file_urls as $fileurl)
                                    {
                                        $files = '';
                                        $exp_val = explode("/", $fileurl);
                                        $filename = $exp_val[count($exp_val) - 1];
                                        $file_extension = explode('.', $filename);
                                        $file_ext = $file_extension[count($file_extension) - 1];
                                        if (in_array($file_ext, array('jpg', 'jpeg', 'jpe', 'png', 'bmp', 'tif', 'tiff', 'JPG', 'JPEG', 'JPE', 'PNG', 'BMP', 'TIF', 'TIFF'))) {
                                            $files = $fileurl;
                                        } else {
                                            $files = MEMBERSHIPLITE_IMAGES_URL . '/file_icon.svg';
                                        }
                                        $imgcontent .= '<div class="arm_old_uploaded_file arm_shortcode_image"><a href="' . esc_url($fileurl) . '" target="__blank"><img alt="" src="' . esc_url($files) . '" width="100px"/></a></div>';    
                                    }

                                    $return_content = $imgcontent;
                                }
                                else
                                {                                   
                                    $return_content = '<div class="arm_old_uploaded_file arm_shortcode_image"><a href="' . esc_url($return_content) . '" target="__blank"><img alt="" src="' . esc_url($fileUrl) . '" width="100px"/></a></div>';
                                }

                            }
                        }
                        else if($arm_field_type == 'select' || $arm_field_type == 'radio' || $arm_field_type == 'checkbox' ){
                            if($arm_field_type == 'select')
                            {
                                if(empty($return_content) || $return_content == '0')
                                {
                                    $return_content = '';
                                }
                            }
                            if(!empty($return_content))
                            {
                                if(($arm_field_type == 'checkbox' && is_array($return_content) )){

                                    $arm_tmp_checkbox_val = !empty($arm_filed_options['options']) ? $arm_filed_options['options'] : array();
                                    $arm_tmp_checkbox_val = apply_filters('arm_modify_tmp_select_val_filter_external', $arm_tmp_checkbox_val,$meta_name);
                                
                                    if(!empty(array_filter($return_content, 'strlen')))
                                    {
                                        foreach($return_content as $arm_tmp_chk_return_key => $arm_tmp_chk_return_val)
                                        {
                                            if($arm_tmp_chk_return_val === '')
                                            {
                                                continue;
                                            }
                                
                                            foreach($arm_tmp_checkbox_val as $arm_tmp_select_key => $arm_tmp_val)
                                            {
                                                $arm_tmp_checkbox_val_arr = explode(':', $arm_tmp_val);
                                                $arm_tmp_selected_option_val = end($arm_tmp_checkbox_val_arr);
                                
                                                if($arm_tmp_selected_option_val == $arm_tmp_chk_return_val)
                                                {
                                                    $return_content[$arm_tmp_chk_return_key] = reset($arm_tmp_checkbox_val_arr);
                                                    break;
                                                }
                                            }
                                        }
                                    }
                                
                                    $return_content = implode(', ', array_filter($return_content, 'strlen'));
                                }else{
                                    $arm_tmp_select_val = !empty($arm_filed_options['options']) ? $arm_filed_options['options'] : '';
                                    $arm_tmp_select_val = apply_filters('arm_modify_tmp_select_val_filter_external', $arm_tmp_select_val,$meta_name);

                                    foreach($arm_tmp_select_val as $arm_tmp_select_key => $arm_tmp_val)
                                    {
                                        $arm_tmp_select_val_arr = explode(':', $arm_tmp_val);
                                        $arm_tmp_selected_option_val = end($arm_tmp_select_val_arr);
                                        if($arm_tmp_selected_option_val == $return_content)
                                        {
                                            $return_content = str_replace(':'.$arm_tmp_selected_option_val, '', $arm_tmp_val);
                                            break;
                                        }
                                    }
                                }
                            }
                        }
                        else if( !empty( $arm_field_type ) ) {
                            $return_content = is_string( $return_content ) ? nl2br( esc_html( $return_content ) ) : $return_content;
                        }else {
                            return '';
                        }
                    break;    
                }
                if(is_array($return_content)){
                    $return_content = $ARMember->arm_array_trim($return_content);
                    $return_content = implode(', ', $return_content);
                }
            }
            $return_content = stripslashes_deep($return_content);
            return $return_content;
        }

        function arm_user_badge_func($atts, $content, $tag) {
            global $ARMember, $arm_load_tipso;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }

            if (current_user_can('administrator')) {
                return;
            }
            global $arm_members_badges, $arm_global_settings;
            $user_id = 0;
            $arm_load_tipso = 1;
            if (!wp_style_is('arm_lite_form_style_css', 'enqueued')) {
                wp_enqueue_style('arm_lite_form_style_css');
            }
            if (!wp_style_is('arm_form_style_css', 'enqueued')) {
                wp_enqueue_style('arm_form_style_css');
            }
            
            if (isset($atts['user_id']) && $atts['user_id'] > 0) {
                $user_id = $atts['user_id'];
            } else if (is_user_logged_in()) {
                $user_id = get_current_user_id();
            }
            if ($user_id > 0) {
                $badge_data = $arm_members_badges->arm_get_user_achievements_detail($user_id);

                if (!empty($badge_data)) {
                    $global_settings = $arm_global_settings->global_settings;
                    $badge_width = !empty($global_settings['badge_width']) ? $global_settings['badge_width'] : 30;
                    $badge_height = !empty($global_settings['badge_height']) ? $global_settings['badge_height'] : 30;
                    $content .= '<div class="arm_user_badges_detail">';
                    foreach ($badge_data as $badge) {
                        $arm_badge_url = $badge['badge_icon'];
                        $content .= '<span class="arm-user-badge armhelptip_front" title="'. esc_attr($badge['badge_title']) .'"><img src="' . esc_url($arm_badge_url) . '" width="' . esc_attr($badge_width) . '" height="' . esc_attr($badge_height) . '" /></span>';
                    }
                    $content .= '</div>';
                }
            }

            return $content;
        }

        function arm_user_planinfo_func($atts, $content, $tag) {
            global $ARMember;
            $arm_check_is_gutenberg_page = $ARMember->arm_check_is_gutenberg_page();
            if($arm_check_is_gutenberg_page)
            {
                return;
            }
            
            if (current_user_can('administrator')) {
                return;
            }
            global $arm_global_settings, $arm_subscription_plans, $arm_payment_gateways;

            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                if (isset($atts['plan_id']) && !empty($atts['plan_id'])) {
                    $plan_id = $atts['plan_id'];

                    $user_plan_ids = arm_get_user_meta($user_id, 'arm_user_plan_ids', true);
                    $user_plan_ids = !empty($user_plan_ids) ? $user_plan_ids : array();
                    $date_format = $arm_global_settings->arm_get_wp_date_format();
                    if (in_array($plan_id, $user_plan_ids)) {
                        
                   
                        if (isset($atts['plan_info']) && !empty($atts['plan_info'])) {
                            $plan_info = trim($atts['plan_info']);
                            $defaultPlanData = $arm_subscription_plans->arm_default_plan_array();
                            $planData = arm_get_user_meta($user_id, 'arm_user_plan_' . $plan_id, true);
                            $userPlanDatameta = !empty($planData) ? $planData : array();
                            $planData = shortcode_atts($defaultPlanData, $userPlanDatameta);
                            switch ($plan_info) {
                                case 'arm_start_plan':
                                       
                                    if(!empty($planData['arm_start_plan'])){
                                        
                                        $content.= date_i18n($date_format, $planData['arm_start_plan']);
                                    }
                                    break;
                                case 'arm_expire_plan':
                                    if(!empty($planData['arm_expire_plan'])){
                                        $content.= date_i18n($date_format, $planData['arm_expire_plan']);
                                    }
                                    break;
                                case 'arm_trial_start':
                                    if(!empty($planData['arm_trial_start'])){
                                        $content.= date_i18n($date_format, $planData['arm_trial_start']);
                                    }
                                    break;
                                case 'arm_trial_end':
                                    if(!empty($planData['arm_trial_end'])){
                                        $content.= date_i18n($date_format, $planData['arm_trial_end']);
                                    }
                                    break;
                                case 'arm_grace_period_end':
                                    if(!empty($planData['arm_grace_period_end'])){
                                        $content.= date_i18n($date_format, $planData['arm_grace_period_end']);
                                    }
                                    break;
                                case 'arm_user_gateway':
                                    if(!empty($planData['arm_user_gateway'])){
                                        $content.= $arm_payment_gateways->arm_gateway_name_by_key($planData['arm_user_gateway']);
                                    }
                                    break;
                                case 'arm_completed_recurring':
                                        $content.= $planData['arm_completed_recurring'];
                                    break;
                                case 'arm_next_due_payment':
                                    if(!empty($planData['arm_next_due_payment'])){
                                        $content.= date_i18n($date_format, $planData['arm_next_due_payment']);
                                    }
                                    break;
                                case 'arm_payment_mode':
                                    if(!empty($planData['arm_payment_mode'])){
                                        if($planData['arm_payment_mode'] == 'auto_debit_subscription'){
                                           $content.= esc_html__('Automatic Subscription', 'ARMember');
                                        }else if($planData['arm_payment_mode'] == 'manual_subscription'){
                                           $content.= esc_html__('Semi Automatic Subscription', 'ARMember'); 
                                        }
                                    }
                                    break;
                                case 'arm_payment_cycle':
                                    if($planData['arm_payment_cycle'] != ''){
                                        $user_selected_payment_cycle = $planData['arm_payment_cycle']; 
                                        $plan_detail = $planData['arm_current_plan_detail'];
                                        $plan_options = arm_maybe_unserialize($plan_detail['arm_subscription_plan_options']);
                                        $payment_cycle_data = $plan_options['payment_cycles'];
                                        
                                        if(!empty($payment_cycle_data)){
                                            if(isset($payment_cycle_data[$user_selected_payment_cycle]) && !empty($payment_cycle_data[$user_selected_payment_cycle])){
                                                $content .= $payment_cycle_data[$user_selected_payment_cycle]['cycle_label'];
                                            }
                                        }
                                    }
                                    break;
                                case 'arm_amount_plan':
                                    if(!empty($planData['arm_current_plan_detail']) && isset($planData['arm_current_plan_detail']['arm_subscription_plan_amount']) ) {
                                        $global_currency = $arm_payment_gateways->arm_get_global_currency();
                                        $plan_amount = $arm_payment_gateways->arm_prepare_amount($global_currency, $planData['arm_current_plan_detail']['arm_subscription_plan_amount']);
                                        $content.= $plan_amount;
                                    }
                                break;
                                case 'default':
                                    break;
                            }
                        }
                    }
                }
            }
            return $content;
        }

        function arm_last_login_history_function() {
            global $wpdb, $ARMember, $current_user, $arm_global_settings;
            $date_format = $arm_global_settings->arm_get_wp_date_format();
            if (current_user_can('administrator') || !is_user_logged_in()) {
                return;
            }
            $user_id = get_current_user_id();
            $user_obj = new WP_User($user_id);
            $login_history_table = $ARMember->tbl_arm_login_history;
            $get_history = $wpdb->get_row($wpdb->prepare("SELECT * FROM `{$login_history_table}` WHERE `arm_user_id` = %d AND `arm_logout_date` != %s ORDER BY arm_history_id LIMIT 1", $user_id, "0000-00-00 00:00:00")); //phpcs:ignore --Reason $login_history_table is a table name

            $output = "";

            $output .= "<table border='0'>";
            $output .= "<tr>";
            $output .= "<th colspan='2'>";
            $output .= esc_html__("Your Last Login History", 'ARMember');
            $output .= "</th>";
            $output .= "</tr>";
            $output .= "<tr>";
            $output .= "<td>" . esc_html__('Last Login IP', 'ARMember') . "</td>";
            $output .= "<td>" . $get_history->arm_logged_in_ip . "<td>";
            $output .= "</tr>";
            $output .= "<tr>";
            $output .= "<td>" . esc_html__('Last Login Date', 'ARMember') . "</td>";
            $output .= "<td>" . date_i18n($date_format, strtotime($get_history->arm_logged_in_date)) . "</td>";
            $output .= "</tr>";
            $output .= "<tr>";
            $output .= "<td>" . esc_html__('Last Login Using', 'ARMember') . "</td>";
            $output .= "<td>" . $get_history->arm_history_browser . "</td>";
            $output .= "</tr>";
            $output .= "</table>";

            echo $output; //phpcs:ignore
        }

        function arm_br2nl($arm_string) {
            return preg_replace('/\<br(\s*)?\/?\>/i', "\n", $arm_string);
        }

        // Escape ALL shortcodes so they show literally instead of executing
        function arm_com_escape_all_shortcodes($content) {
            
            // Replace [ and ] with ARM HTML entities
            if(!empty($content)){
                $content= str_replace(['[', ']'], ['&#ARM91;', '&#ARM93;'], $content);
            }    

            return $content;
        }

        // Escaped ALL shortcodes return to [ and ]
        function arm_com_descaped_all_shortcodes($content) {
            
            // Replace [ and ] with HTML entities
            if(!empty($content)){
                $content= str_replace(['&#ARM91;', '&#ARM93;'], ['&#91;', '&#93;'], $content);
            }    

            return $content;
        }
    }
}
global $arm_shortcodes;
$arm_shortcodes = new ARM_shortcodes();
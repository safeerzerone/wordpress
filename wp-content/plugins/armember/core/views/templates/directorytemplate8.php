<?php 

if(! defined('ABSPATH')) exit;

if (isset($user) && !empty($user))
{
    global $arm_member_forms, $arm_members_directory, $arm_shortcodes;

    $tempopt = $templateOpt['arm_options'];
    $tempSlug = $templateOpt['arm_slug'];
    $tempId = !empty($templateOpt['arm_id']) ? $templateOpt['arm_id'] : 0;

    $member_field_detail_content = $arm_members_directory->arm_template_display_member_details($tempopt, $user, 1);

    $social_content = '';
    $slected_social_fields = isset($tempopt['arm_social_fields']) ? $tempopt['arm_social_fields'] : array();

    if (!empty($slected_social_fields)) {
        foreach ($slected_social_fields as $skey) {
            if (isset($args['is_preview']) && $args['is_preview'] == 1) {
                $social_content .= "<div class='arm_social_prof_div arm_user_social_fields arm_social_field_" . esc_attr($skey) . "'><a target='_blank' href='#'></a></div>";
            } else {
                $spfMetaKey = 'arm_social_field_' . $skey;
                $skey_field = arm_get_user_meta($user['ID'], $spfMetaKey, true);
                $skey_field = $arm_shortcodes->arm_com_escape_all_shortcodes($skey_field);
                $skey_field = $arm_shortcodes->arm_com_descaped_all_shortcodes($skey_field);

                if (!empty($skey_field)) {
                    $social_content .= "<div class='arm_social_prof_div arm_user_social_fields arm_social_field_" . esc_attr($skey) . "'><a target='_blank' href='" . esc_url($skey_field) . "'></a></div>";
                }
            }
        }
    }

    $fileContent .= '<div class="arm_user_block">';
    $fileContent .= '<div class="arm_user_block_inner">';

    $fileContent .= '<div class="arm_user_avatar" tabindex="-1">' . $user['profile_picture'] . '</div>';

    $fileContent .= '<div class="arm_user_fields_block">';

    $fileContent .= '<div class="arm_user_info_sub_block">';
    $fileContent .= '<div class="arm_user_username_and_joining_date_block">';
    $fileContent .= '<a class="arm_user_link" href="' . esc_url($user['user_link']) . '"><span>' . $arm_shortcodes->arm_com_descaped_all_shortcodes($arm_shortcodes->arm_com_escape_all_shortcodes($user['full_name'])) . '</span></a>';
    $fileContent .= $member_field_detail_content['member_joining_date_content'];
    $fileContent .= '</div>';
    $fileContent .= $user['arm_badges_detail'];
    $fileContent .= '</div>';

    $fileContent .= '<div class="arm_user_actions_sub_block">';
    if(!empty($social_content)){
        $fileContent .= "<div class='arm_user_social_blocks'>" . $social_content . "</div>";
    }
    $fileContent .= '<div class="arm_view_profile_btn_wrapper">';
    $fileContent = apply_filters( 'arm_modify_member_directory_content_before_profile_btn', $fileContent, $tempopt, $tempId, $tempSlug, $user['ID'] );
    $fileContent .= '<a href="' . esc_url($user['user_link']) . '" class="arm_view_profile_user_link">' . $arm_view_profile_label . '</a>';
    $fileContent = apply_filters( 'arm_modify_member_directory_content_after_profile_btn', $fileContent, $tempopt, $tempId, $tempSlug, $user['ID'] );
    $fileContent .= '</div>';
    $fileContent .= "<div class='arm_view_profile_dropdown_wrapper'><button class='arm_view_profile_dropdown_btn'><i class='armfa armfa-caret-down armfa-lg'></i></button></div>";
    $fileContent .= '</div>';

    $fileContent .= '</div>';

    $fileContent .= '</div>'; 
    $fileContent .= "<div class='arm_member_details_section'>" . $member_field_detail_content['member_detail_content'] . "</div>";
    $fileContent .= '</div>'; 
}

?>
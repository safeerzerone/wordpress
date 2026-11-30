<?php 
global $arm_member_forms, $arm_members_directory, $arm_shortcodes;
if (isset($user) && !empty($user))
{
    $tempopt = $templateOpt['arm_options'];
    $tempSlug = $templateOpt['arm_slug'];
    $tempId = !empty($templateOpt['arm_id']) ? $templateOpt['arm_id'] : 0;
    
	$fileContent .= '<div class="arm_user_block">';
		$fileContent .= '<div class="arm_user_block_left">';
		$fileContent .= '<div class="arm_user_avatar" tabindex="-1">' . $user['profile_picture'] . '</div>';
		$fileContent .= '</div>';
		$fileContent .= '<div class="arm_user_block_right">';
            $fileContent .= '<div class="arm_user_top">';
            
            $fileContent .= '<div class="arm_user_top_left">';
                $fileContent .= '<a class="arm_user_link" href="' . esc_url($user['user_link']) . '">' . $arm_shortcodes->arm_com_descaped_all_shortcodes($arm_shortcodes->arm_com_escape_all_shortcodes($user['full_name'])) . '</a>';
                $fileContent .= $user['arm_badges_detail'];
            $fileContent .= "</div>";
            $fileContent .= "<div class='arm_user_social_blocks'>";
			
            $slected_social_fields = isset($tempopt['arm_social_fields']) ? $tempopt['arm_social_fields'] : array();
            if (!empty($slected_social_fields)) {
                foreach ($slected_social_fields as $skey) {
                    if (isset($args['is_preview']) && $args['is_preview'] == 1) {
                        $fileContent .= "<div class='arm_social_prof_div arm_user_social_fields arm_social_field_".esc_attr($skey)."'><a target='_blank' href='#'></a></div>";
                    } else {
                        $spfMetaKey = 'arm_social_field_'.$skey;
                        if (in_array($skey, $slected_social_fields)) {
                            $skey_field = arm_get_user_meta($user['ID'],$spfMetaKey,true);
                            $skey_field = $arm_shortcodes->arm_com_escape_all_shortcodes($skey_field);
                            $skey_field = $arm_shortcodes->arm_com_descaped_all_shortcodes($skey_field);
                            if( isset($skey_field) && !empty($skey_field) ) {
                                $fileContent .= "<div class='arm_social_prof_div arm_user_social_fields arm_social_field_".esc_attr($skey)."'><a target='_blank' href='".esc_url($skey_field)."'></a></div>";
                            }
                        }
                    }
                }
            }
            $member_field_detail_content = $arm_members_directory->arm_template_display_member_details($tempopt,$user,1);

			$fileContent .= "</div>";
            $fileContent .= '</div>';
            $fileContent .= '<div class="armclear"></div>';
            $fileContent .= '<div class="arm_user_joined">'.  $member_field_detail_content['member_joining_date_content'].'</div>';
            $fileContent .= $member_field_detail_content['member_detail_content'];
            $fileContent = apply_filters( 'arm_modify_member_directory_content_before_profile_btn', $fileContent, $tempopt, $tempId, $tempSlug, $user['ID'] );
            $fileContent .= '<div class="arm_view_profile_btn_wrapper">';
            $fileContent .= '<a href="' . esc_url($user['user_link']) . '" class="arm_view_profile_user_link">' . $arm_view_profile_label . '</a>';
            $fileContent .= '</div>';
            $fileContent = apply_filters( 'arm_modify_member_directory_content_after_profile_btn', $fileContent, $tempopt, $tempId, $tempSlug, $user['ID'] );
		$fileContent .= '</div>';

		$fileContent .= '<div class="armclear"></div>';

	$fileContent .= '</div>';
}

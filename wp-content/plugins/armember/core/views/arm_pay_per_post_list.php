<?php 
if ( ! defined( 'ABSPATH' ) ) exit;

global $arm_common_lite,$arm_version;
$filter_search = (!empty($_POST['sSearch'])) ? sanitize_text_field($_POST['sSearch']) : '';//phpcs:ignore
if (isset($_REQUEST['arm_default_paid_post_save'])) { //phpcs:ignore
	do_action('arm_save_default_paid_post', $_REQUEST); //phpcs:ignore
}

if(!wp_style_is( 'arm_lite_post_metabox_css', 'enqueued' ) && defined('MEMBERSHIPLITE_URL')){
    wp_enqueue_style('arm_lite_post_metabox_css', MEMBERSHIPLITE_URL . '/css/arm_post_metaboxes.css', array(), MEMBERSHIP_VERSION);
}
wp_enqueue_style('arm_post_metaboxes_css', MEMBERSHIP_URL . '/css/arm_post_metaboxes.css', array(), MEMBERSHIP_VERSION); //phpcs:ignore
wp_enqueue_script('arm_tinymce', MEMBERSHIP_URL . '/js/arm_tinymce_member.js', array(), MEMBERSHIP_VERSION); //phpcs:ignore

$arm_is_pro_latest = version_compare($arm_version, '7.2', '>' ) ? 'true' : 'false';
$arm_is_pro_active = 'true';
?>

<style type="text/css" title="currentStyle">
	.paginate_page a{display:none;}
	#poststuff #post-body {margin-top: 32px;}
	.ColVis_Button{display:none;}
</style>

<script type="text/javascript" charset="utf-8">
// <![CDATA[
    var __ARM_PRO_ACTIVE = "<?php echo esc_html($arm_is_pro_active); ?>";
    var __ARM_PRO_LATEST = "<?php echo esc_html($arm_is_pro_latest) ?>";
    var __ARM_SEPERATOR = "|~|ARM|~|";
jQuery(document).ready( function () {
    arm_load_paid_post_list_grid(false);
});

function arm_load_paid_post_list_filtered_grid(data)
{   
    var tbl = jQuery('#armember_datatable').dataTable(); 
        
    tbl.fnDeleteRow(data);
      
    jQuery('#armember_datatable').dataTable().fnDestroy();
    arm_load_paid_post_list_grid();
}

jQuery(document).on('keyup','#armmanagepost_search',function(e){
    var arm_search = jQuery(this).val();
    jQuery('#armmanagepost_search').val(arm_search)
    if(e.keyCode == 13)
    {
        jQuery('#armember_datatable').dataTable().fnDestroy();
        arm_load_paid_post_list_grid();
    }
})

function arm_paid_post_grid_filter_grid(){
    jQuery('#armember_datatable').dataTable().fnDestroy();
    arm_load_paid_post_list_grid();
}

function show_grid_loader() {
    jQuery(".dataTables_scroll").hide();
    jQuery(".footer").hide();
    jQuery('.arm_loading_grid').show();
}

function arm_load_paid_post_list_grid(is_filtered){

	var __ARM_Showing = '<?php echo addslashes(esc_html__('Showing','ARMember')); //phpcs:ignore ?>';
    var __ARM_Showing_empty = '<?php echo addslashes(esc_html__('Showing','ARMember').' <span class="arm-black-350 arm_font_size_15">0</span> - <span class="arm-black-350 arm_font_size_15">0</span> of <span class="arm-black-350 arm_font_size_15">0</span> '.esc_html__('Posts','ARMember')); //phpcs:ignore ?>';
    var __ARM_to = '-';
    var __ARM_of = '<?php echo addslashes(esc_html__('of','ARMember')); //phpcs:ignore ?>';
    var __ARM_Entries = ' <?php echo addslashes(esc_html__('Posts','ARMember')); //phpcs:ignore ?>';
    var __ARM_Show = '<?php echo addslashes(esc_html__('Show','ARMember')); //phpcs:ignore ?> ';
    var __ARM_NO_FOUND = '<?php echo addslashes(esc_html__('No paid post found.','ARMember')); //phpcs:ignore ?>';
    var __ARM_NO_MATCHING = '<?php echo addslashes(esc_html__('No matching records found.','ARMember')); //phpcs:ignore ?>';
	var nonce=jQuery('input[name="arm_wp_nonce"]').val();

    var search_term = jQuery('#armmanagepost_search').val();
    var db_search_term = (typeof search_term !== 'undefined' && search_term !== '') ? search_term : '';

	var ajax_url = '<?php echo esc_url(admin_url("admin-ajax.php")); //phpcs:ignore ?>';
	var table = jQuery('#armember_datatable').dataTable({
		"sDom": '<"H"Cfr>t<"footer"ipl>',
		"sPaginationType": "four_button",
		"sProcessing": show_grid_loader(),
        "oLanguage": {
            "sProcessing": show_grid_loader(),
            "sInfo": __ARM_Showing + " <span class='arm-black-350 arm_font_size_15'>_START_</span> " + __ARM_to + " <span class='arm-black-350 arm_font_size_15'>_END_</span> " + __ARM_of + " _TOTAL_ " + __ARM_Entries,
            "sInfoEmpty": __ARM_Showing_empty,
           
            "sLengthMenu": __ARM_Show + "_MENU_",
            "sEmptyTable": __ARM_NO_FOUND,
            "sZeroRecords": __ARM_NO_MATCHING,
        },
        "language":{
            "searchPlaceholder": "Search",
            "search":"",
        },
        "bProcessing": false,
        "bServerSide": true,
        "sAjaxSource": ajax_url,
		"bJQueryUI": true,
		"bPaginate": true,
		"sServerMethod": "POST",
		"bAutoWidth" : false,
        "sScrollX": "100%",
        "bScrollCollapse": true,
		"aaSorting": [],
		"aoColumnDefs": [
			{ "bVisible": false, "aTargets": [] },
			{"sClass": "center control", "aTargets": [0]},
			{ "bSortable": false, "aTargets": [0,2,4,5] },
            { "sClass": "arm_padding_right_0", "aTargets": [0] },
            { "sClass": "arm_padding_left_24", "aTargets": [2,3] },
            {"sClass":"arm_min_width_290","aTargets":[3,4]},
			{"sClass":"arm_min_width_130","aTargets":[1,2,5]}
		],
        "responsive": {
			details: {
				type: 'column',
				target: '' // This removes the dtr-control click event
			}   
		},
		"iCookieDuration": 60 * 60,
        "sCookiePrefix": "arm_datatable_",
        "aLengthMenu": [10, 25, 50, 100, 150, 200],
        "fnStateSave": function (oSettings, oData) {
            oData.aaSorting = [];
            oData.abVisCols = [];
            this.oApi._fnCreateCookie(
                oSettings.sCookiePrefix + oSettings.sInstance,
                this.oApi._fnJsonString(oData),
                oSettings.iCookieDuration,
                oSettings.sCookiePrefix,
                oSettings.fnCookieCallback
            );
        },
		"stateSaveParams":function(oSettings,oData){
			oData.start=0;
		},
		"fnPreDrawCallback": function () {
            show_grid_loader();
        },
        "fnCreatedRow": function (nRow, aData, iDataIndex) {
            jQuery(nRow).find('.arm_grid_action_wrapper').each(function () {
				jQuery(this).parent().addClass('armGridActionTD');
				jQuery(this).parent().attr('data-key', 'armGridActionTD');
				if(jQuery(this).html()==""){
					jQuery(this).parent().hide(0);
					jQuery(this).parent().css('visibility','hidden');
				}
				if(jQuery(this).hasClass('arm_no_expand')){
					jQuery(this).closest('tr').addClass('arm_no_expand');
				}
			});
        },
        "fnStateLoadParams": function (oSettings, oData) {
            oData.iLength = 10;
            oData.iStart = 0;
        },
		"fnServerParams": function (aoData) {
            aoData.push({'name': 'action', 'value': 'get_paid_post_data'});
            aoData.push({'name': 'sSearch', 'value': db_search_term});
			aoData.push({'name': '_wpnonce', 'value': nonce});
        },
		"fnDrawCallback":function(){
			arm_show_data();
			jQuery('.arm_loading_grid').hide();           
            jQuery(".dataTables_scroll").show();
            jQuery(".footer").show();
			if (jQuery.isFunction(jQuery().tipso)) {
                jQuery('.armhelptip').each(function () {
                    jQuery(this).tipso({
                        position: 'top',
                        size: 'small',
                        background: '#939393',
                        color: '#ffffff',
                        width: false,
                        maxWidth: 400,
                        useTitle: true
                    });
                });
            }
            table.dataTable().fnAdjustColumnSizing(false);
			jQuery('#arm_paid_post_grid_filter_btn').removeAttr('disabled');
			var datatable = jQuery('#armember_datatable').DataTable();
			var dataTableHeaderElements = datatable.columns().header();	
			for (var i = 0; i< dataTableHeaderElements.length; i++) {
				if(typeof dataTableHeaderElements[i].dataset.key != 'undefined')
				{
					if(!jQuery(dataTableHeaderElements[i]).is(':visible')){
						var i = i - 1;
						jQuery(dataTableHeaderElements[i]).addClass('arm_last_dt_col');                           
						break;
					}
				}
			}
		}
	});
	var filter_box = jQuery('#arm_filter_wrapper').html();
	jQuery('div#armember_datatable_filter').parent().append(filter_box);
	// jQuery('#arm_filter_wrapper').remove();
    if(typeof db_search_term != 'undefined'){
		jQuery('#armmanagepost_search:last-child').val(db_search_term);
	}
}
function ChangeID(id) {
	document.getElementById('delete_id').value = id;
}

jQuery(document).ready(function(){
    jQuery(document).on('click', '.wrap #armember_datatable.collapsed tr.shown td:not([data-action="selectDay"],.armGridActionTD)', function (e) {
		
		var tr = jQuery(this).closest('tr');
		var class_name = jQuery(this).closest('tr').attr('class');
		var _wpnonce = jQuery('input[name="arm_wp_nonce"]').val();
		var row = jQuery('#armember_datatable').DataTable().row(tr);	
		row.child.hide();
		tr.removeClass('shown');
		tr.addClass('hide');
	});

    jQuery(document).on('click', '.wrap #armember_datatable.collapsed tr:not(.arm_child_transaction_row,.shown,.arm_filter_child_row,.arm_detail_expand_container,.arm_detail_expand_container_child_row) td:not([data-action="selectDay"],.armGridActionTD)', function (e) {
		
		jQuery('.arm_child_transaction_row').hide();
		jQuery('tr.shown .arm_show_paid_post').trigger('click');
		var id = jQuery(this).closest('tr').find('.arm_show_paid_post').attr('data-id');
        if(typeof id != 'undefined' && id != '')
        {
            var tr = jQuery(this).closest('tr');
            var class_name = jQuery(this).closest('tr').attr('class');
            var _wpnonce = jQuery('input[name="arm_wp_nonce"]').val();
            var row = jQuery('#armember_datatable').DataTable().row(tr);
            var datatable = jQuery('#armember_datatable').DataTable();
            var dataTableHeaderElements = datatable.columns().header();		
            var headers = [];
            var headers_label = [];
            for (var i = 0; i< dataTableHeaderElements.length; i++) {
                if(typeof dataTableHeaderElements[i].dataset.key != 'undefined' && !jQuery(dataTableHeaderElements[i]).is(':visible'))
                {
                    key = dataTableHeaderElements[i].dataset.key;
                    label = jQuery(dataTableHeaderElements[i]).text();
                    headers.push(key);
                    headers_label.push(label);
                }
            }
            // Open this row
            if (row.child()) {
                row.child.show();
                tr.removeClass('hide');
                jQuery('.arm_detail_expand_container').removeAttr('style');
                tr.addClass('shown');
            }
            else{
                row.child.show();
                tr.removeClass('hide');
                row.child(activity_child_format(id,headers,headers_label,_wpnonce), class_name +" "+"arm_detail_expand_container").show();
                tr.addClass('shown');
            }
        }
	});
});

function activity_child_format(d,headers,headers_label,_wpnonce) {
    var header_labels = headers_label.join(__ARM_SEPERATOR);
	var encoded_header_labels = encodeURIComponent(header_labels);
    var response1 = '</div><div class="arm_child_row_div_'+d+'" style="justify-self:center;text-align:center"></><img class="arm_load_subscription_plans" src="<?php echo MEMBERSHIPLITE_IMAGES_URL; //phpcs:ignore ?>/arm_loader.gif" alt="<?php esc_attr_e('Load More', 'ARMember'); ?>"div>';
    jQuery.ajax({
        type: "POST",
        url: __ARMAJAXURL,
        data: "action=get_paid_post_expand_grid&post_id=" + d + "&exclude_headers="+headers+"&header_label="+encoded_header_labels+"&_wpnonce=" + _wpnonce,
        dataType: 'html',
        success: function (response) {
            jQuery('.arm_child_row_div_'+d).html(response);
            jQuery('.arm_child_row_div_'+d).removeAttr('style');
        }
    });
    return response1;
}

// ]]>
</script>

<?php

$get_msg = !empty($_GET['msg']) ? esc_html( sanitize_text_field($_GET['msg']) ) : ''; //phpcs:ignore
if( isset( $_GET['status'] ) && 'success' == $_GET['status'] ){ //phpcs:ignore
	echo "<script type='text/javascript'>";
		echo "jQuery(document).ready(function(){";
			echo "armToast('" . $get_msg . "','success');"; //phpcs:ignore
			echo "var pageurl = ArmRemoveVariableFromURL( document.URL, 'status' );";  
			echo "pageurl = ArmRemoveVariableFromURL( pageurl, 'msg' );";  
			echo "window.history.pushState( { path: pageurl }, '', pageurl );";
		echo "});";
	echo "</script>";
}

$filter_search = (!empty($_POST['search'])) ? sanitize_text_field($_POST['search']) : '';//phpcs:ignore

global $arm_members_activity;
$setact = 0;
global $check_sorting;
$setact = $arm_members_activity->$check_sorting();

global $wpdb, $ARMember, $arm_global_settings;
$user_table = $ARMember->tbl_arm_members;
$user_meta_table = $wpdb->usermeta;

$PaidPostContentTypes = array('page' => esc_html__('Page', 'ARMember'), 'post' => esc_html__('Post', 'ARMember'));
$custom_post_types = get_post_types(array('public' => true, '_builtin' => false, 'show_ui' => true), 'objects');
if (!empty($custom_post_types)) {
	foreach ($custom_post_types as $cpt) {
		$PaidPostContentTypes[$cpt->name] = $cpt->label;
	}
}
?>
<div class="wrap arm_page arm_paid_posts_main_wrapper">
	<div class="content_wrapper arm_paid_posts_wrapper arm_position_relative" id="content_wrapper" >
		<div class="arm_loading_grid" style="display: none;"><?php echo $arm_common_lite->arm_loader_img_func(); //phpcs:ignore ?></div>
		<div class="page_title">
			<?php esc_html_e('Manage Paid Posts','ARMember');?>
			<div class="arm_add_new_item_box">
				<a class="greensavebtn arm_add_paid_post_link" href="javascript:void(0)"><img align="absmiddle" src="<?php echo MEMBERSHIPLITE_IMAGES_URL //phpcs:ignore ?>/add_new_icon.svg"><span><?php esc_html_e('Add Paid Post', 'ARMember') ?></span></a>
			</div>	
			<div class="armclear"></div>
		</div>		
        <div class="arm_solid_divider"></div>
        <div class="arm_filter_wrapper" id="arm_filter_wrapper" style="display:none;">
            <div class="arm_datatable_filters_options arm_filters_searchbox">
                <div class="sltstandard">
                    <div class="arm_confirm_box_btn_container arm_margin_0" bis_skin_checked="1">
                        <div class="arm_dt_filter_block arm_datatable_searchbox">
                            <div class="arm_datatable_filter_item">
                                <label class="arm_padding_0"><input type="text" placeholder="<?php esc_attr_e( 'Search Post', 'ARMember' ); ?>" id="armmanagepost_search" value="<?php echo esc_attr($filter_search); ?>" tabindex="0"></label>
                            </div>				
                        </div>
                        <div class="arm_filter_child_row arm_margin_left_12">
                            <div>
                                <input type="button" class="armemailaddbtn" id="arm_paid_post_grid_filter_btn" onclick="arm_paid_post_grid_filter_grid();" value="<?php esc_html_e('Apply','ARMember');?>">
                                <input type="button" class="arm_cancel_btn arm_margin_left_12 hidden_section" value="<?php esc_html_e('Clear','ARMember');?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
		<div class="arm_paid_posts_list arm_main_wrapper_seperator">
			<form method="GET" id="subscription_plans_list_form" class="data_grid_list">
				<input type="hidden" name="page" value="<?php echo isset( $arm_slugs->paid_post ) ? esc_attr($arm_slugs->paid_post) : '';?>" />
				<input type="hidden" name="armaction" value="list" />
				<div id="armmainformnewlist" class="armember_activity_datatable_div ">
					<table cellpadding="0" cellspacing="0" border="0" class="display arm_hide_datatable" id="armember_datatable">
						<thead>
							<tr>
								<?php /*<th style="max-width:140px"><?php esc_html_e('Enable / Disable Paid Post','ARMember');?></th>*/ ?>
                                <th class=""></th>
								<th data-key="arm_post_id"><?php esc_html_e('Post ID','ARMember');?></th>
								<th data-key="arm_paid_post_id"><?php esc_html_e('Paid Post ID','ARMember');?></th>
								<th data-key="arm_post_title"><?php esc_html_e('Post Title','ARMember');?></th>
								<th data-key="arm_post_type"><?php esc_html_e('Post Type','ARMember');?></th>
								<th data-key="arm_total_users"><?php esc_html_e(' Members','ARMember');?></th>
								<th class="armGridActionTD"></th>
							</tr>
						</thead>
					</table>
					<div class="armclear"></div>
					<input type="hidden" name="show_hide_columns" id="show_hide_columns" value="<?php esc_html_e('Columns','ARMember');?>"/>
					<input type="hidden" name="search_grid" id="search_grid" value="<?php esc_html_e('Search','ARMember');?>"/>
					<input type="hidden" name="entries_grid" id="entries_grid" value="<?php esc_html_e('plans','ARMember');?>"/>
					<input type="hidden" name="show_grid" id="show_grid" value="<?php esc_html_e('Show','ARMember');?>"/>
					<input type="hidden" name="showing_grid" id="showing_grid" value="<?php esc_html_e('Showing','ARMember');?>"/>
					<input type="hidden" name="to_grid" id="to_grid" value="<?php esc_html_e('to','ARMember');?>"/>
					<input type="hidden" name="of_grid" id="of_grid" value="<?php esc_html_e('of','ARMember');?>"/>
					<input type="hidden" name="no_match_record_grid" id="no_match_record_grid" value="<?php esc_html_e('No matching plans found','ARMember');?>"/>
					<input type="hidden" name="no_record_grid" id="no_record_grid" value="<?php esc_html_e('No subscription plans found.','ARMember');?>"/>
					<input type="hidden" name="filter_grid" id="filter_grid" value="<?php esc_html_e('filtered from','ARMember');?>"/>
					<input type="hidden" name="totalwd_grid" id="totalwd_grid" value="<?php esc_html_e('total','ARMember');?>"/>
					<?php $wpnonce = wp_create_nonce( 'arm_wp_nonce' );?>
                    <input type="hidden" name="arm_wp_nonce" value="<?php echo esc_attr($wpnonce);?>"/>
				</div>
				<div class="footer_grid"></div>
			</form>
		</div>
		<div class="armclear"></div>
		<br>
		
	</div>
</div>

<?php require_once(MEMBERSHIPLITE_VIEWS_DIR.'/arm_view_member_details.php')?>

<!--./******************** Paid Post Members List ********************/.-->
<div class="arm_members_list_detail_popup popup_wrapper arm_members_list_detail_popup_wrapper" >
	<div class="arm_loading_grid" id="arm_loading_grid_members" style="display: none;"><?php echo $arm_common_lite->arm_loader_img_func(); //phpcs:ignore ?></div>
    <div class="popup_wrapper_inner" style="overflow: hidden;">
        <div class="popup_header page_title">
            <span class="popup_close_btn arm_popup_close_btn arm_members_list_detail_close_btn"></span>
            <span class="add_rule_content"><?php esc_html_e('Members Details', 'ARMember'); ?><span class="arm_member_paid_post_name"></span></span>
        </div>
        <div class="popup_content_text arm_members_list_detail_popup_text">
            <table width="100%" cellspacing="0" class="display arm_no_margin" id="armember_datatable_1" >
                <thead>
                    <tr>
                        <th class="arm_width_250"><?php esc_html_e('Username', 'ARMember'); ?></th>
                        <th class="arm_width_400"><?php esc_html_e('Email', 'ARMember'); ?></th>
                        <th class="arm-no-sort arm_width_170 center" ><?php esc_html_e('View Detail', 'ARMember'); ?></th>
                    </tr>
                </thead>
            </table>
            <input type="hidden" name="search_grid" id="search_grid" value="<?php esc_html_e('Search','ARMember');?>"/>
            <input type="hidden" name="entries_grid" id="entries_grid" value="<?php esc_html_e('members','ARMember');?>"/>
            <input type="hidden" name="show_grid" id="show_grid" value="<?php esc_html_e('Show','ARMember');?>"/>
            <input type="hidden" name="showing_grid" id="showing_grid" value="<?php esc_html_e('Showing','ARMember');?>"/>
            <input type="hidden" name="to_grid" id="to_grid" value="<?php esc_html_e('to','ARMember');?>"/>
            <input type="hidden" name="of_grid" id="of_grid" value="<?php esc_html_e('of','ARMember');?>"/>
            <input type="hidden" name="no_match_record_grid" id="no_match_record_grid" value="<?php esc_html_e('No matching members found','ARMember');?>"/>
            <input type="hidden" name="no_record_grid" id="no_record_grid" value="<?php esc_html_e('No members found.','ARMember');?>"/>
            <input type="hidden" name="filter_grid" id="filter_grid" value="<?php esc_html_e('filtered from','ARMember');?>"/>
            <input type="hidden" name="totalwd_grid" id="totalwd_grid" value="<?php esc_html_e('total','ARMember');?>"/>
            <?php $wpnonce = wp_create_nonce( 'arm_wp_nonce' );?>
            <input type="hidden" name="arm_wp_nonce" value="<?php echo esc_attr($wpnonce);?>"/>
        </div>
        <div class="armclear"></div>
    </div>
</div>
<!--./******************** Add New Paid Post Form ********************/.-->


<div class="arm_paid_post_cycle_detail_popup popup_wrapper arm_import_user_list_detail_popup_wrapper <?php echo (is_rtl()) ? 'arm_page_rtl' : ''; ?>" style="width:850px; min-height: 200px;">    
    <div>
        <div class="popup_header">
            <span class="popup_close_btn arm_popup_close_btn arm_paid_post_cycle_detail_close_btn"></span>
            <input type="hidden" id="arm_edit_plan_user_id" />
            <span class="add_rule_content"><?php esc_html_e('Paid Post Cycles', 'ARMember'); ?> <span class="arm_paid_post_name"></span></span>
        </div>
        <div class="arm_paid_post_cycle_text arm_text_align_center" >
        	<div class="arm_width_100_pct" style="margin: 45px auto;">	<img src="<?php echo MEMBERSHIPLITE_IMAGES_URL."/arm_loader.gif"; //phpcs:ignore ?>"></div>
        </div>

    </div>

</div>
<script type="text/javascript">
    __ARM_Showing = '<?php esc_html_e('Showing','ARMember'); ?>';
    __ARM_Showing_empty = '<?php esc_html_e('Showing 0 to 0 of 0 members','ARMember'); ?>';
    __ARM_to = '<?php esc_html_e('to','ARMember'); ?>';
    __ARM_of = '<?php esc_html_e('of','ARMember'); ?>';
    __ARM_members = '<?php esc_html_e('members','ARMember'); ?>';
    __ARM_Show = '<?php esc_html_e('Members per page','ARMember'); ?>';
    __ARM_NO_FOUNT = '<?php esc_html_e('No members found.','ARMember'); ?>';
    __ARM_NO_MATCHING = '<?php esc_html_e('No matching members found.','ARMember'); ?>';
</script>

<script type="text/javascript" charset="utf-8">
var ARM_IMAGE_URL = "<?php echo MEMBERSHIP_IMAGES_URL; //phpcs:ignore ?>";
// <![CDATA[
jQuery(window).on("load", function () {
	document.onkeypress = stopEnterKey;
});
// ]]>
jQuery(document).ready( function ($) {
	jQuery(document).on('click', '.arm_remove_selected_itembox', function () {
		jQuery(this).parents('.arm_paid_post_itembox').remove();
		if(jQuery('#arm_paid_post_items .arm_paid_post_itembox').length == 0) {
			jQuery('#arm_paid_post_items_input').attr('required', 'required');
			jQuery('#arm_paid_post_items').hide();
		}
		return false;
	});	
});



</script>
<?php
	echo $ARMember->arm_get_need_help_html_content('paid-posts-list'); //phpcs:ignore
?>
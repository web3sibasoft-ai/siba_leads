<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Siba Leads
Description: Lead extensions without changing Perfex core.
Version: 1.2.8
Requires at least: 3.0.*
Author: Siba
*/

define('SIBA_LEADS_MODULE_NAME', 'siba_leads');
define('SIBA_LEADS_VERSION', '1.2.8');
hooks()->add_action('admin_init', 'siba_leads_sync_release_version', 99);
define('SIBA_LEADS_REPOSITORY', 'https://github.com/web3sibasoft-ai/siba-leads.git');
// Temporary: show maintenance page on all admin leads pages. Set to false to restore.
define('SIBA_LEADS_MAINTENANCE_MODE', false);

hooks()->add_action('modules_loaded', 'siba_leads_load_helpers');
hooks()->add_action('admin_init', 'siba_leads_init_menu');
hooks()->add_action('admin_init', 'siba_leads_register_permissions');
hooks()->add_filter('staff_permissions', 'siba_leads_filter_staff_permissions');
hooks()->add_filter('relation_values', 'siba_leads_filter_relation_values');
hooks()->add_action('admin_init', 'siba_leads_mark_csv_import_window');
hooks()->add_action('admin_init', 'siba_leads_guard_maintenance_mode', 0);
hooks()->add_action('admin_init', 'siba_leads_guard_duplicate_phone', 1);
hooks()->add_action('admin_init', 'siba_leads_guard_create_permission', 1);
hooks()->add_action('app_admin_head', 'siba_leads_load_admin_css');
hooks()->add_action('app_admin_footer', 'siba_leads_load_admin_js');
hooks()->add_action('app_admin_footer', 'siba_leads_process_csv_import_assignments');
hooks()->add_filter('module_' . SIBA_LEADS_MODULE_NAME . '_action_links', 'siba_leads_action_links');
hooks()->add_filter('sidebar_menu_items', 'siba_leads_ensure_leads_menu_children', 1000);
hooks()->add_filter('setup_menu_items', 'siba_leads_ensure_setup_teams_menu', 1000);
hooks()->add_filter('before_lead_added', 'siba_leads_filter_website_payload', 5);
hooks()->add_filter('before_lead_added', 'siba_leads_filter_before_lead_added');
hooks()->add_filter('before_lead_added', 'siba_leads_filter_lead_location_fields', 20);
hooks()->add_filter('before_lead_added', 'siba_leads_filter_profile_fields', 25);
hooks()->add_filter('before_lead_added', 'siba_leads_filter_inject_pipeline_tag', 28);
hooks()->add_filter('before_lead_added', 'siba_leads_filter_lead_tags_no_autocreate', 30);
hooks()->add_filter('before_insert_lead_from_email_integration', 'siba_leads_filter_inject_pipeline_tag', 28);
hooks()->add_action('lead_created', 'siba_leads_action_ensure_pipeline_tag', 5);
hooks()->add_action('lead_created', 'siba_leads_action_apply_requested_pipeline_tag', 6);
hooks()->add_action('lead_created', 'siba_leads_action_lead_created');
hooks()->add_action('lead_created', 'siba_leads_action_website_lead_created', 30);
hooks()->add_action('lead_status_changed', 'siba_leads_action_lead_status_changed_pipeline_tag');
hooks()->add_action('after_lead_updated', 'siba_leads_action_apply_requested_pipeline_tag', 20);
hooks()->add_filter('before_insert_lead_from_email_integration', 'siba_leads_filter_before_email_lead');
hooks()->add_filter('before_insert_lead_from_email_integration', 'siba_leads_filter_lead_location_fields', 20);
hooks()->add_filter('before_insert_lead_from_email_integration', 'siba_leads_filter_profile_fields', 25);
hooks()->add_filter('before_insert_lead_from_email_integration', 'siba_leads_filter_lead_tags_no_autocreate', 30);
hooks()->add_action('pre_admin_init', 'siba_leads_intercept_lead_location_post', 1);
hooks()->add_action('pre_admin_init', 'siba_leads_intercept_lead_tags_post', 1);
hooks()->add_action('after_lead_updated', 'siba_leads_persist_location_on_save');
hooks()->add_action('after_lead_updated', 'siba_leads_persist_profile_on_save');
hooks()->add_action('after_lead_updated', 'siba_leads_action_website_lead_updated', 30);
hooks()->add_action('lead_modal_profile_bottom', 'siba_leads_lead_modal_location_seed');
hooks()->add_action('lead_modal_profile_bottom', 'siba_leads_lead_modal_profile_seed');
hooks()->add_action('lead_modal_profile_bottom', 'siba_leads_lead_modal_form_meta_seed');
hooks()->add_action('lead_modal_profile_bottom', 'siba_leads_lead_modal_pipeline_seed');
hooks()->add_action('after_lead_tabs_content', 'siba_leads_lead_modal_outcome_banner');
hooks()->add_action('after_lead_lead_tabs', 'siba_leads_lead_modal_timeline_tab', 5);
hooks()->add_action('after_lead_tabs_content', 'siba_leads_lead_modal_timeline_pane', 5);
hooks()->add_action('after_lead_lead_tabs', 'siba_leads_lead_modal_order_tab');
hooks()->add_action('web_to_lead_form_submitted', 'siba_leads_action_web_to_lead_submitted');
hooks()->add_action('lead_created_from_email_integration', 'siba_leads_action_email_lead_created');
hooks()->add_filter('not_importable_leads_fields', 'siba_leads_not_importable_leads_fields');
hooks()->add_filter('before_create_staff_member', 'siba_leads_didar_filter_staff_didar_id');
hooks()->add_filter('before_update_staff_member', 'siba_leads_didar_filter_staff_didar_id');
hooks()->add_action('app_admin_footer', 'siba_leads_didar_inject_staff_didar_id_field');
hooks()->add_action('siba_sms_register_patterns', 'siba_leads_register_sms_patterns');
hooks()->add_action('admin_init', 'siba_leads_ensure_intro_sms_option', 5);
hooks()->add_action('admin_init', 'siba_leads_flush_pending_intro_sms', 90);
hooks()->add_action('after_cron_run', 'siba_leads_cron_auto_intro_sms');
hooks()->add_action('siba_sms_queue_status_changed','siba_leads_intro_sms_queue_changed',10,2);

register_cron_task('siba_leads_cron_auto_intro_sms');

register_activation_hook(SIBA_LEADS_MODULE_NAME, 'siba_leads_module_activation_hook');
register_language_files(SIBA_LEADS_MODULE_NAME, [SIBA_LEADS_MODULE_NAME]);

/**
 * Ensure Siba SMS intro-mode option exists even if siba_sms was activated earlier.
 */
function siba_leads_ensure_intro_sms_option(): void
{
    if (get_option('siba_sms_lead_intro_mode') === false) {
        add_option('siba_sms_lead_intro_mode', 'manual');
    }
}

/**
 * Opportunistically flush a few pending automated intro SMS jobs while staff browse admin.
 */
function siba_leads_flush_pending_intro_sms(): void
{
    if (!function_exists('siba_leads_intro_sms_is_automated') || !siba_leads_intro_sms_is_automated()) {
        return;
    }
    if (!function_exists('siba_leads_process_pending_intro_sms')) {
        return;
    }

    $last = (int) get_option('siba_leads_intro_sms_flush_at');
    if ($last > 0 && (time() - $last) < 20) {
        return;
    }
    update_option('siba_leads_intro_sms_flush_at', (string) time());
    siba_leads_process_pending_intro_sms(5);
}

/**
 * Hook bridge: pattern registration lives in the intro SMS helper.
 */
if (!function_exists('siba_leads_register_sms_patterns')) {
    function siba_leads_register_sms_patterns(): void
    {
        if (!function_exists('siba_leads_load_helpers')) {
            return;
        }
        siba_leads_load_helpers();
        // Re-check after helper load — helper defines the real implementation.
        $helper = __DIR__ . '/helpers/siba_leads_intro_sms_helper.php';
        if (is_file($helper)) {
            require_once $helper;
        }
        if (function_exists('siba_sms_register_pattern')) {
            if (!defined('SIBA_LEADS_SMS_PATTERN_AGENT_INTRO')) {
                define('SIBA_LEADS_SMS_PATTERN_AGENT_INTRO', 'siba_leads_agent_intro');
            }
            siba_sms_register_pattern([
                'key'         => SIBA_LEADS_SMS_PATTERN_AGENT_INTRO,
                'label'       => _l('siba_leads_sms_pattern_agent_intro'),
                'description' => _l('siba_leads_sms_pattern_agent_intro_desc'),
                'sample'      => 'سلام من %agent_name% هستم با شماره %agent_phone% داخلی %agent_extension% تماس بگیرید',
                'variables'   => [
                    'agent_name'      => 'string',
                    'agent_phone'     => 'string',
                    'agent_extension' => 'string',
                ],
                'module' => SIBA_LEADS_MODULE_NAME,
                'event'  => 'sale_agent_introduction',
            ]);
        }
    }
}

function siba_leads_module_activation_hook()
{
    require_once __DIR__ . '/install.php';
}

function siba_leads_load_helpers()
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    get_instance()->load->helper(SIBA_LEADS_MODULE_NAME . '/siba_leads');

    // Ensure team-role option exists without requiring module reactivation.
    if (get_option('siba_leads_team_roles') === '' || get_option('siba_leads_team_roles') === false) {
        add_option('siba_leads_team_roles', json_encode([
            'sales'   => 0,
            'support' => 0,
            'tech'    => 0,
        ]));
    }

    if (get_option('siba_leads_team_org_units') === '' || get_option('siba_leads_team_org_units') === false) {
        add_option('siba_leads_team_org_units', json_encode([
            'sales'   => 0,
            'support' => 0,
            'tech'    => 0,
        ]));
    }

    if (get_option(SIBA_LEADS_AUTO_ASSIGN_OPTION) === false || get_option(SIBA_LEADS_AUTO_ASSIGN_OPTION) === '') {
        add_option(SIBA_LEADS_AUTO_ASSIGN_OPTION, '1');
    }

    if (get_option(SIBA_LEADS_RR_OPTION) === false || get_option(SIBA_LEADS_RR_OPTION) === '') {
        add_option(SIBA_LEADS_RR_OPTION, '0');
    }

    if (get_option('siba_leads_didar_base_url') === false || get_option('siba_leads_didar_base_url') === '') {
        add_option('siba_leads_didar_base_url', 'https://app.didar.me');
    }
    if (get_option('siba_leads_didar_api_key') === false) {
        add_option('siba_leads_didar_api_key', '');
    }
    if (get_option('siba_leads_didar_pipeline_id') === false) {
        add_option('siba_leads_didar_pipeline_id', '');
    }
    if (get_option('siba_leads_didar_ssl_verify') === false || get_option('siba_leads_didar_ssl_verify') === '') {
        add_option('siba_leads_didar_ssl_verify', '1');
    }

    if (function_exists('siba_leads_didar_ensure_staff_didar_id_column')) {
        siba_leads_didar_ensure_staff_didar_id_column();
    }
    if (function_exists('siba_leads_didar_ensure_mapping_tables')) {
        siba_leads_didar_ensure_mapping_tables();
    }

    // Create Backlog column and sync legacy unassigned leads once.
    if (function_exists('siba_leads_ensure_backlog_status')) {
        siba_leads_ensure_backlog_status();
        if (get_option('siba_leads_backlog_synced') !== '1') {
            siba_leads_sync_unassigned_into_backlog();
            add_option('siba_leads_backlog_synced', '1');
            update_option('siba_leads_backlog_synced', '1');
        }
    }

    // Schema ensure is cached via option siba_leads_columns_ready (skip on hot paths).
    if (function_exists('siba_leads_ensure_lead_columns')) {
        siba_leads_ensure_lead_columns();
    }

    if (function_exists('siba_leads_ensure_failure_reasons_table')) {
        siba_leads_ensure_failure_reasons_table();
    }
}

function siba_leads_register_permissions()
{
    $capabilities = [];
    $capabilities['capabilities'] = [
        'view'     => _l('permission_view') . ' (' . _l('siba_leads_permission_view_own') . ')',
        'view_all' => _l('permission_view') . ' (' . _l('permission_global') . ')',
        'create'   => _l('permission_create'),
        'edit'     => _l('permission_edit'),
        'delete'         => _l('siba_leads_permission_deleting_leads'),
        'restore_failed' => _l('siba_leads_permission_restore_failed'),
        'view_reports'   => _l('siba_leads_permission_view_reports'),
        'manage_teams'   => _l('siba_leads_permission_manage_teams'),
        'ai_call_guide'  => _l('siba_leads_permission_ai_call_guide'),
    ];

    // Individual report pages (tabs). Staff need the matching capability, or view_reports for all.
    if (function_exists('siba_leads_reports_tabs')) {
        foreach (siba_leads_reports_tabs() as $tab) {
            $labelKey = 'siba_leads_reports_' . $tab;
            $capabilities['capabilities']['report_' . $tab] = _l('siba_leads_permission_report_prefix') . ' ' . _l($labelKey);
        }
    }

    register_staff_capabilities(
        SIBA_LEADS_MODULE_NAME,
        $capabilities,
        _l('siba_leads')
    );
}

/**
 * Rename core Leads → Delete capability title to "Deleting leads".
 * The lead modal delete button is gated by staff_can('delete', 'leads').
 *
 * @param array $permissions
 * @param array $data
 * @return array
 */
function siba_leads_filter_staff_permissions($permissions, $data = [])
{
    if (isset($permissions['leads']['capabilities']['delete'])) {
        $permissions['leads']['capabilities']['delete'] = _l('siba_leads_permission_deleting_leads');
    }

    return $permissions;
}

/**
 * Point lead relation links (e.g. task modal "related to") at Siba Leads workspace.
 *
 * @param array $values
 * @return array
 */
function siba_leads_filter_relation_values($values)
{
    $type = $values['type'] ?? '';
    if ($type !== 'lead' && $type !== 'leads') {
        return $values;
    }

    $id = (int) ($values['id'] ?? 0);
    if ($id > 0) {
        $values['link'] = admin_url('siba_leads?open_lead=' . $id);
    }

    return $values;
}

function siba_leads_init_menu()
{
    $CI = &get_instance();

    $canView    = is_admin() || staff_can('view', SIBA_LEADS_MODULE_NAME);
    $canReports = function_exists('siba_leads_can_view_reports')
        ? siba_leads_can_view_reports()
        : (is_admin() || staff_can('view_reports', SIBA_LEADS_MODULE_NAME));
    $canTeams   = function_exists('siba_leads_can_manage_teams')
        ? siba_leads_can_manage_teams()
        : (is_admin() || staff_can('manage_teams', SIBA_LEADS_MODULE_NAME));

    if (!$canView && !$canReports && !$canTeams && !is_admin()) {
        return;
    }

    // Registered early; siba_leads_ensure_leads_menu_children re-injects after menu_setup.
    if ($canView) {
        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-workspace',
            'name'     => _l('siba_leads_workspace'),
            'href'     => admin_url('siba_leads'),
            'position' => 99,
        ]);

        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-filtered',
            'name'     => _l('siba_leads_filtered'),
            'href'     => admin_url('siba_leads/filtered'),
            'position' => 95,
        ]);

        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-successful',
            'name'     => _l('siba_leads_successful'),
            'href'     => admin_url('siba_leads/successful'),
            'position' => 96,
        ]);

        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-failed',
            'name'     => _l('siba_leads_failed'),
            'href'     => admin_url('siba_leads/failed'),
            'position' => 98,
        ]);
    }

    if ($canReports) {
        $defaultReport = function_exists('siba_leads_reports_default_tab')
            ? siba_leads_reports_default_tab()
            : 'sources';
        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-reports',
            'name'     => _l('siba_leads_reports'),
            'href'     => admin_url('siba_leads/reports?report=' . $defaultReport),
            'position' => 97,
        ]);
    }

    if ($canTeams) {
        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-teams',
            'name'     => _l('siba_leads_teams'),
            'href'     => admin_url('siba_leads/teams'),
            'position' => 100,
        ]);

        $CI->app_menu->add_setup_menu_item('siba-leads-teams', [
            'name'     => _l('siba_leads_teams'),
            'href'     => admin_url('siba_leads/teams'),
            'position' => 36,
        ]);
    }

    if (is_admin()) {
        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-ai-settings',
            'name'     => _l('siba_leads_ai_settings'),
            'href'     => admin_url('siba_leads/ai_settings'),
            'position' => 104,
        ]);

        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-didar',
            'name'     => _l('siba_leads_didar_migration'),
            'href'     => admin_url('siba_leads/didar'),
            'position' => 102,
        ]);

        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-failure-reasons',
            'name'     => _l('siba_leads_failure_reasons'),
            'href'     => admin_url('siba_leads/failure_reasons'),
            'position' => 101,
        ]);

        $CI->app_menu->add_sidebar_children_item('leads', [
            'slug'     => 'siba-leads-tags',
            'name'     => _l('siba_leads_tags'),
            'href'     => admin_url('siba_leads/tags'),
            'position' => 103,
        ]);

        $CI->app_menu->add_setup_menu_item('siba-leads-failure-reasons', [
            'name'     => _l('siba_leads_failure_reasons'),
            'href'     => admin_url('siba_leads/failure_reasons'),
            'position' => 37,
        ]);

        $CI->app_menu->add_setup_menu_item('siba-leads-tags', [
            'name'     => _l('siba_leads_tags'),
            'href'     => admin_url('siba_leads/tags'),
            'position' => 38,
        ]);

        $CI->app_menu->add_setup_menu_item('siba-leads-ai-settings', [
            'name'     => _l('siba_leads_ai_settings'),
            'href'     => admin_url('siba_leads/ai_settings'),
            'position' => 39,
        ]);
    }
}

/**
 * Menu Setup rebuilds Leads children from saved JSON and drops unknown items
 * because the Leads parent has no collapse=true. Re-attach our children last.
 */
function siba_leads_ensure_leads_menu_children($items)
{
    if (!is_array($items)) {
        return $items;
    }

    $canView    = is_admin() || staff_can('view', SIBA_LEADS_MODULE_NAME);
    $canReports = function_exists('siba_leads_can_view_reports')
        ? siba_leads_can_view_reports()
        : (is_admin() || staff_can('view_reports', SIBA_LEADS_MODULE_NAME));
    $canTeams   = function_exists('siba_leads_can_manage_teams')
        ? siba_leads_can_manage_teams()
        : (is_admin() || staff_can('manage_teams', SIBA_LEADS_MODULE_NAME));

    if (!$canView && !$canReports && !$canTeams && !is_admin()) {
        return $items;
    }

    foreach ($items as $key => $item) {
        if (($item['slug'] ?? '') !== 'leads') {
            continue;
        }

        if (!isset($items[$key]['children']) || !is_array($items[$key]['children'])) {
            $items[$key]['children'] = [];
        }

        $children = $items[$key]['children'];
        $slugs    = array_column($children, 'slug');

        if ($canView && !in_array('siba-leads-workspace', $slugs, true)) {
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-workspace',
                'name'        => _l('siba_leads_workspace'),
                'href'        => admin_url('siba_leads'),
                'position'    => 99,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        }

        if ($canView && !in_array('siba-leads-filtered', $slugs, true)) {
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-filtered',
                'name'        => _l('siba_leads_filtered'),
                'href'        => admin_url('siba_leads/filtered'),
                'position'    => 95,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        } elseif ($canView) {
            foreach ($children as $cIdx => $child) {
                if (($child['slug'] ?? '') === 'siba-leads-filtered') {
                    $children[$cIdx]['href'] = admin_url('siba_leads/filtered');
                    $children[$cIdx]['name'] = _l('siba_leads_filtered');
                    break;
                }
            }
        }

        if ($canView && !in_array('siba-leads-successful', $slugs, true)) {
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-successful',
                'name'        => _l('siba_leads_successful'),
                'href'        => admin_url('siba_leads/successful'),
                'position'    => 96,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        }

        if ($canView && !in_array('siba-leads-failed', $slugs, true)) {
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-failed',
                'name'        => _l('siba_leads_failed'),
                'href'        => admin_url('siba_leads/failed'),
                'position'    => 98,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        }

        if ($canReports && !in_array('siba-leads-reports', $slugs, true)) {
            $defaultReport = function_exists('siba_leads_reports_default_tab')
                ? siba_leads_reports_default_tab()
                : 'sources';
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-reports',
                'name'        => _l('siba_leads_reports'),
                'href'        => admin_url('siba_leads/reports?report=' . $defaultReport),
                'position'    => 97,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        }

        if ($canTeams && !in_array('siba-leads-teams', $slugs, true)) {
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-teams',
                'name'        => _l('siba_leads_teams'),
                'href'        => admin_url('siba_leads/teams'),
                'position'    => 100,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        }

        if (is_admin() && !in_array('siba-leads-didar', $slugs, true)) {
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-didar',
                'name'        => _l('siba_leads_didar_migration'),
                'href'        => admin_url('siba_leads/didar'),
                'position'    => 102,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        }

        if (is_admin() && !in_array('siba-leads-failure-reasons', $slugs, true)) {
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-failure-reasons',
                'name'        => _l('siba_leads_failure_reasons'),
                'href'        => admin_url('siba_leads/failure_reasons'),
                'position'    => 101,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        }

        if (is_admin() && !in_array('siba-leads-tags', $slugs, true)) {
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-tags',
                'name'        => _l('siba_leads_tags'),
                'href'        => admin_url('siba_leads/tags'),
                'position'    => 103,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        }

        if (is_admin() && !in_array('siba-leads-ai-settings', $slugs, true)) {
            $children[] = [
                'parent_slug' => 'leads',
                'slug'        => 'siba-leads-ai-settings',
                'name'        => _l('siba_leads_ai_settings'),
                'href'        => admin_url('siba_leads/ai_settings'),
                'position'    => 104,
                'icon'        => '',
                'badge'       => [],
                'href_attrs'  => [],
            ];
        }

        $items[$key]['children'] = $children;
        break;
    }

    return $items;
}

function siba_leads_ensure_setup_teams_menu($items)
{
    if (!is_array($items)) {
        return $items;
    }

    $canTeams = function_exists('siba_leads_can_manage_teams')
        ? siba_leads_can_manage_teams()
        : (is_admin() || staff_can('manage_teams', SIBA_LEADS_MODULE_NAME));

    if (!$canTeams && !is_admin()) {
        return $items;
    }

    $haveTeams = false;
    $haveReasons = false;
    $haveTags = false;
    $haveAiSettings = false;
    foreach ($items as $item) {
        $slug = $item['slug'] ?? '';
        if ($slug === 'siba-leads-teams') {
            $haveTeams = true;
        }
        if ($slug === 'siba-leads-failure-reasons') {
            $haveReasons = true;
        }
        if ($slug === 'siba-leads-tags') {
            $haveTags = true;
        }
        if ($slug === 'siba-leads-ai-settings') {
            $haveAiSettings = true;
        }
    }

    if ($canTeams && !$haveTeams) {
        $items['siba-leads-teams'] = [
            'slug'       => 'siba-leads-teams',
            'name'       => _l('siba_leads_teams'),
            'href'       => admin_url('siba_leads/teams'),
            'position'   => 36,
            'icon'       => 'fa fa-users',
            'badge'      => [],
            'href_attrs' => [],
            'children'   => [],
        ];
    }

    if (is_admin() && !$haveReasons) {
        $items['siba-leads-failure-reasons'] = [
            'slug'       => 'siba-leads-failure-reasons',
            'name'       => _l('siba_leads_failure_reasons'),
            'href'       => admin_url('siba_leads/failure_reasons'),
            'position'   => 37,
            'icon'       => 'fa fa-ban',
            'badge'      => [],
            'href_attrs' => [],
            'children'   => [],
        ];
    }

    if (is_admin() && !$haveTags) {
        $items['siba-leads-tags'] = [
            'slug'       => 'siba-leads-tags',
            'name'       => _l('siba_leads_tags'),
            'href'       => admin_url('siba_leads/tags'),
            'position'   => 38,
            'icon'       => 'fa fa-tags',
            'badge'      => [],
            'href_attrs' => [],
            'children'   => [],
        ];
    }

    if (is_admin() && !$haveAiSettings) {
        $items['siba-leads-ai-settings'] = [
            'slug'       => 'siba-leads-ai-settings',
            'name'       => _l('siba_leads_ai_settings'),
            'href'       => admin_url('siba_leads/ai_settings'),
            'position'   => 39,
            'icon'       => 'fa fa-robot',
            'badge'      => [],
            'href_attrs' => [],
            'children'   => [],
        ];
    }

    return $items;
}

function siba_leads_load_admin_css()
{
    echo '<link href="' . module_dir_url(SIBA_LEADS_MODULE_NAME, 'assets/css/style.css?v=1.2.1-job-subgroup') . '" rel="stylesheet" type="text/css">';
}

function siba_leads_load_admin_js()
{
    $hideFields = [
        'lead_value'       => _l('lead_value'),
        'default_language' => _l('localization_default_language'),
        'lead_public'      => _l('lead_public'),
        'whatsapp_enable'  => 'Whatsapp Enable',
    ];

    $CI = &get_instance();
    $provinces = function_exists('siba_leads_get_active_provinces') ? siba_leads_get_active_provinces() : [];
    $citiesByProvince = function_exists('siba_leads_get_active_cities_by_province')
        ? siba_leads_get_active_cities_by_province()
        : [];
    $citiesUrl = admin_url('siba_leads/get_cities');
    $jobGroups = function_exists('siba_leads_get_active_job_groups') ? siba_leads_get_active_job_groups() : [];
    $positions = function_exists('siba_leads_get_active_positions') ? siba_leads_get_active_positions() : [];

    echo '<script>window.sibaLeadsHideLeadFields = ' . json_encode($hideFields, JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsTagMustExist = ' . json_encode(_l('siba_leads_tag_must_exist'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsMarkPaidConfirm = ' . json_encode(_l('siba_leads_card_mark_paid_confirm'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsDuplicatePhone = ' . json_encode(_l('siba_leads_duplicate_phone'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsDuplicatePhoneWarning = ' . json_encode(_l('siba_leads_duplicate_phone_warning'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsProvinces = ' . json_encode($provinces, JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsCitiesByProvince = ' . json_encode(
        (object) $citiesByProvince,
        JSON_UNESCAPED_UNICODE
    ) . ';</script>';
    echo '<script>window.sibaLeadsCitiesUrl = ' . json_encode($citiesUrl) . ';</script>';
    echo '<script>window.sibaLeadsLocationLabels = ' . json_encode([
        'province' => _l('siba_leads_province'),
        'city'     => _l('siba_leads_city'),
        'select'   => _l('dropdown_non_selected_tex'),
        'loading'  => _l('siba_leads_city_loading'),
        'pickProvinceFirst' => _l('siba_leads_pick_province_first'),
    ], JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsProfileLabels = ' . json_encode([
        'nationalCode'  => _l('siba_leads_national_code'),
        'phonenumber2'  => _l('siba_leads_phonenumber2'),
        'position'      => _l('siba_leads_position'),
        'jobGroup'      => _l('siba_leads_job_group'),
        'birthDate'     => _l('birth_date'),
        'select'        => _l('dropdown_non_selected_tex'),
    ], JSON_UNESCAPED_UNICODE) . ';</script>';
    $formMetaLabels = [
        'title'               => _l('siba_leads_website_form_info'),
        'formIdentifier'      => _l('form_identifier'),
        'formSourceLink'      => _l('form_source_link'),
        'formSourcePageTitle' => _l('form_source_page_title'),
        'smsVerification'     => _l('sms_verification'),
        'smsVerified'         => _l('siba_leads_sms_verified'),
        'smsUnverified'       => _l('siba_leads_sms_unverified'),
        'trackingId'          => _l('demo_request_tracking_id'),
        'packageNumber'       => _l('user_package_number'),
        'requestType'         => _l('request_type'),
        'descriptionMap'      => _l('siba_leads_form_description_map'),
        'extraMeta'           => _l('siba_leads_form_extra_meta'),
        'attribution'         => [],
    ];
    if (function_exists('siba_leads_attribution_columns')) {
        foreach (siba_leads_attribution_columns() as $attrCol) {
            $formMetaLabels['attribution'][$attrCol] = _l($attrCol);
        }
    }
    echo '<script>window.sibaLeadsFormMetaLabels = ' . json_encode($formMetaLabels, JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsAttributionColumns = ' . json_encode(
        function_exists('siba_leads_attribution_columns') ? siba_leads_attribution_columns() : [],
        JSON_UNESCAPED_UNICODE
    ) . ';</script>';
    echo '<script>window.sibaLeadJobSubGroups = ' . json_encode(siba_leads_get_job_sub_groups(), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadJobGroups = ' . json_encode($jobGroups, JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadPositions = ' . json_encode($positions, JSON_UNESCAPED_UNICODE) . ';</script>';
    $defaultCountryId = function_exists('siba_leads_default_country_id') ? siba_leads_default_country_id() : 0;
    echo '<script>window.sibaLeadsDefaultCountryId = ' . (int) $defaultCountryId . ';</script>';

    $orderRequiredFields = [];
    if (function_exists('siba_leads_order_required_field_defs')) {
        $orderRequiredFields = array_keys(siba_leads_order_required_field_defs());
    }
    echo '<script>window.sibaLeadsOrderRequiredFields = ' . json_encode(array_values($orderRequiredFields), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsOrderRequiredStarTitle = ' . json_encode(_l('siba_leads_order_required_star'), JSON_UNESCAPED_UNICODE) . ';</script>';

    $failureReasons = [];
    if (function_exists('siba_leads_ensure_failure_reasons_table')) {
        siba_leads_ensure_failure_reasons_table();
        $CI->load->model('siba_leads/siba_leads_failure_reasons_model');
        $failureReasons = $CI->siba_leads_failure_reasons_model->get();
    }
    echo '<script>window.sibaLeadsFailureReasons = ' . json_encode($failureReasons, JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsFailLabels = ' . json_encode([
        'title'           => _l('siba_leads_mark_failed'),
        'hint'            => _l('siba_leads_mark_failed_hint'),
        'reason'          => _l('siba_leads_failure_reason'),
        'confirm'         => _l('siba_leads_mark_failed_confirm'),
        'reasonRequired'  => _l('siba_leads_mark_failed_reason_required'),
        'description'     => _l('siba_leads_failure_description'),
        'noReasons'       => _l('siba_leads_mark_failed_no_reasons'),
        'select'          => _l('dropdown_non_selected_tex'),
        'close'           => _l('close'),
    ], JSON_UNESCAPED_UNICODE) . ';</script>';

    $CI->load->view('siba_leads/partials/mark_failed_modal', ['reasons' => $failureReasons]);

    echo '<script>window.sibaLeadsTimelineLabels = ' . json_encode([
        'loadError' => _l('siba_leads_timeline_load_error'),
    ], JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsMoveFailed = ' . json_encode(_l('siba_leads_move_failed'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsAiCallGuideTitle = ' . json_encode(_l('siba_leads_card_ai_call_guide'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsAiCallGuideLoading = ' . json_encode(_l('siba_leads_ai_call_guide_loading'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsAiCallGuideClose = ' . json_encode(_l('close'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsAiCallGuideError = ' . json_encode(_l('siba_leads_ai_call_guide_api_error'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsAiCallGuideDenied = ' . json_encode(_l('siba_leads_ai_call_guide_denied'), JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsIntroSmsLabels = ' . json_encode([
        'confirm'   => _l('siba_leads_intro_sms_confirm'),
        'sending'   => _l('siba_leads_intro_sms_sending'),
        'success'   => _l('siba_leads_intro_sms_sent_success'),
        'failed'    => _l('siba_leads_intro_sms_send_failed'),
        'sent'      => _l('siba_leads_intro_sms_sent'),
        'notSent'   => _l('siba_leads_intro_sms_not_sent'),
        'send'      => _l('siba_leads_intro_sms_send'),
        'manualOnly'=> _l('siba_leads_intro_sms_manual_only'),
        'denied'    => _l('siba_leads_intro_sms_denied'),
        'queued'    => _l('siba_leads_intro_sms_queued'),
        'processing' => _l('siba_leads_intro_sms_processing'),
        'failedState' => _l('siba_leads_intro_sms_failed_state'),
        'unknown'   => _l('siba_leads_intro_sms_unknown'),
    ], JSON_UNESCAPED_UNICODE) . ';</script>';
    echo '<script>window.sibaLeadsIntroSmsMode = ' . json_encode(
        function_exists('siba_leads_intro_sms_mode') ? siba_leads_intro_sms_mode() : 'manual',
        JSON_UNESCAPED_UNICODE
    ) . ';</script>';
    echo '<script src="' . module_dir_url(SIBA_LEADS_MODULE_NAME, 'assets/js/siba_leads.js?v=' . SIBA_LEADS_VERSION . '.' . filemtime(__DIR__ . '/assets/js/siba_leads.js')) . '"></script>';
}

function siba_leads_action_links($actions)
{
    $actions[] = '<a href="' . admin_url('siba_leads') . '">' . _l('siba_leads_workspace') . '</a>';
    return $actions;
}

/**
 * Keep custom local columns out of core CSV import pipeline.
 * This avoids import failures on environments that added NOT NULL lead columns.
 */
function siba_leads_not_importable_leads_fields($fields)
{
    if (!is_array($fields)) {
        $fields = [];
    }

    $fields[] = 'converted_by_lead_manager';

    return array_values(array_unique($fields));
}

/** Release metadata only; schema remains the existing version2. */
function siba_leads_sync_release_version(): void
{
    $CI = &get_instance();
    $row = $CI->db->select('installed_version')->where('module_name', SIBA_LEADS_MODULE_NAME)->get(db_prefix() . 'modules')->row_array();
    if ($row && version_compare((string) $row['installed_version'], SIBA_LEADS_VERSION, '<')) {
        $CI->db->where('module_name', SIBA_LEADS_MODULE_NAME)->where('installed_version', $row['installed_version'])->update(db_prefix() . 'modules', ['installed_version' => SIBA_LEADS_VERSION]);
    }

    if (get_option('siba_leads_openrouter_api_key') === false) {
        add_option('siba_leads_openrouter_api_key', '');
    }
    $orModel = get_option('siba_leads_openrouter_model');
    if ($orModel === false) {
        add_option('siba_leads_openrouter_model', 'recursive/flint-v1.0:free');
    } elseif ($orModel === '') {
        update_option('siba_leads_openrouter_model', 'recursive/flint-v1.0:free');
    }
    if (get_option('siba_leads_openrouter_ssl_verify') === false) {
        add_option('siba_leads_openrouter_ssl_verify', '1');
    }
    if (get_option('siba_leads_ai_provider') === false) {
        add_option('siba_leads_ai_provider', 'gemini');
    }
    if (get_option('siba_leads_ai_execution_mode') === false) {
        add_option('siba_leads_ai_execution_mode', 'server');
    }
    if (get_option('siba_leads_gemini_api_key') === false) {
        add_option('siba_leads_gemini_api_key', '');
    }
    if (get_option('siba_leads_gemini_model') === false) {
        add_option('siba_leads_gemini_model', 'gemini-2.5-flash');
    }
    if (get_option('siba_leads_gemini_temperature') === false) {
        add_option('siba_leads_gemini_temperature', '0.2');
    }
    if (get_option('siba_leads_gemini_max_tokens') === false) {
        add_option('siba_leads_gemini_max_tokens', '8192');
    }
}

hooks()->add_action('admin_init',function(){if((string)get_option('siba_leads_targets_schema')!=='122'){require_once __DIR__.'/helpers/siba_leads_sales_targets_helper.php';siba_leads_sales_targets_schema();update_option('siba_leads_targets_schema','122');}},90);

// This menu and its data access do not alter permissions on the Leads workspace or its older reports.
hooks()->add_filter('sidebar_menu_items','siba_leads_personal_sales_menu',1100);
function siba_leads_personal_sales_menu($items){
    if(!is_array($items))return $items;
    require_once __DIR__.'/helpers/siba_leads_sales_access_helper.php';$access=siba_leads_sales_access();
    if(!$access['can_view'])return $items;
    $child=['parent_slug'=>'leads','slug'=>'siba-sales-performance','name'=>$access['can_view_all']?'عملکرد تیم فروش':'عملکرد فروش من','href'=>admin_url('siba_leads/sales_targets'),'position'=>94,'icon'=>'','badge'=>[],'href_attributes'=>[]];
    foreach($items as $key=>$item){if(($item['slug']??'')!=='leads')continue;
        $children=$item['children']??[];foreach($children as $c)if(($c['slug']??'')==='siba-sales-performance')return $items;
        $items[$key]['children'][]=$child;return $items;
    }
    $items['leads']=['slug'=>'leads','name'=>_l('siba_leads'),'href'=>'#','collapse'=>true,'position'=>30,'icon'=>'fa-solid fa-bullseye','badge'=>[],'children'=>[$child],'href_attributes'=>[]];
    return $items;
}
hooks()->add_action('admin_init',function(){if((string)get_option('siba_leads_sales_access_schema')!=='124'){require_once __DIR__.'/helpers/siba_leads_sales_access_helper.php';siba_leads_sales_access_schema();update_option('siba_leads_sales_access_schema','124');}},89);

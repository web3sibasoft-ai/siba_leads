<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="tw-mb-4">
                    <h4 class="tw-my-0 tw-font-bold tw-text-xl"><?= e($title); ?></h4>
                    <p class="text-muted tw-mb-0 tw-mt-1"><?= e(_l('siba_leads_failed_desc')); ?></p>
                </div>

                <div class="panel_s">
                    <div class="panel-body">
                        <?= form_open(admin_url('siba_leads/failed'), ['method' => 'get', 'id' => 'siba-leads-failed-filters']); ?>
                        <div class="row">
                            <div class="col-md-3">
                                <?= render_select(
                                    'reason_id',
                                    $reasons ?? [],
                                    ['id', 'title'],
                                    'siba_leads_failure_reason',
                                    !empty($filters['reason_id']) ? (int) $filters['reason_id'] : '',
                                    ['data-none-selected-text' => _l('dropdown_non_selected_tex')],
                                    [],
                                    '',
                                    '',
                                    true
                                ); ?>
                            </div>
                            <div class="col-md-3">
                                <?= render_select(
                                    'outcome_by',
                                    $staff ?? [],
                                    ['staffid', ['firstname', 'lastname']],
                                    'siba_leads_outcome_by',
                                    !empty($filters['outcome_by']) ? (int) $filters['outcome_by'] : '',
                                    ['data-none-selected-text' => _l('dropdown_non_selected_tex')],
                                    [],
                                    '',
                                    '',
                                    true
                                ); ?>
                            </div>
                            <div class="col-md-3">
                                <?= render_select(
                                    'assigned',
                                    $staff ?? [],
                                    ['staffid', ['firstname', 'lastname']],
                                    'leads_dt_assigned',
                                    !empty($filters['assigned']) ? (int) $filters['assigned'] : '',
                                    ['data-none-selected-text' => _l('dropdown_non_selected_tex')],
                                    [],
                                    '',
                                    '',
                                    true
                                ); ?>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="date_from" class="control-label"><?= e(_l('siba_leads_failed_date_from')); ?></label>
                                    <div class="input-group date">
                                        <input type="text"
                                               id="date_from"
                                               name="date_from"
                                               class="form-control siba-jalali-datepicker"
                                               value="<?= e($filters['date_from'] ?? ''); ?>"
                                               autocomplete="off">
                                        <div class="input-group-addon">
                                            <i class="fa-regular fa-calendar calendar-icon"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="date_to" class="control-label"><?= e(_l('siba_leads_failed_date_to')); ?></label>
                                    <div class="input-group date">
                                        <input type="text"
                                               id="date_to"
                                               name="date_to"
                                               class="form-control siba-jalali-datepicker"
                                               value="<?= e($filters['date_to'] ?? ''); ?>"
                                               autocomplete="off">
                                        <div class="input-group-addon">
                                            <i class="fa-regular fa-calendar calendar-icon"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3">
                            <?= render_input(
                                'q',
                                'search',
                                $filters['q'] ?? '',
                                'search'
                            ); ?>

                            <p class="text-muted tw-text-sm">
                                <?= e(_l('siba_leads_failed_search_hint')); ?>
                            </p>
                                
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="per_page" class="control-label"><?= e(_l('per_page')); ?></label>
                                    <select name="per_page" id="per_page" class="form-control selectpicker">
                                        <?php foreach ([25, 50, 100] as $n) { ?>
                                            <option value="<?= (int) $n; ?>"<?= (int) ($per_page ?? 50) === $n ? ' selected' : ''; ?>>
                                                <?= (int) $n; ?>
                                            </option>
                                        <?php } ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6 tw-flex tw-items-end tw-gap-2" style="padding-top:25px;">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fa fa-filter"></i> <?= _l('filter'); ?>
                                </button>
                                <a href="<?= admin_url('siba_leads/failed'); ?>" class="btn btn-default">
                                    <?= _l('clear'); ?>
                                </a>
                                <a href="<?= admin_url('siba_leads'); ?>" class="btn btn-default">
                                    <i class="fa-solid fa-table-columns"></i>
                                    <?= _l('siba_leads_kanban'); ?>
                                </a>
                            </div>
                        </div>
                        <?= form_close(); ?>

                        <hr />

                        <?php
                        $page = max(1, (int) ($page ?? 1));
                        $perPage = max(1, (int) ($per_page ?? 50));
                        $totalRows = max(0, (int) ($total_rows ?? 0));
                        $totalPages = max(1, (int) ($total_pages ?? 1));
                        $pageBase = (string) ($page_base ?? admin_url('siba_leads/failed'));
                        $pageUrl = static function (int $n) use ($pageBase): string {
                            $sep = strpos($pageBase, '?') === false ? '?' : '&';

                            return $pageBase . $sep . 'page=' . $n;
                        };
                        $fromRow = $totalRows > 0 ? (($page - 1) * $perPage) + 1 : 0;
                        $toRow = min($totalRows, $page * $perPage);
                        ?>

                        <?php if ($totalRows > 0) { ?>
                            <div class="tw-flex tw-items-center tw-justify-between tw-flex-wrap tw-gap-2 tw-mb-3">
                                <p class="text-muted tw-mb-0">
                                    <?= e(_l('siba_leads_failed_pagination_summary', [
                                        $fromRow,
                                        $toRow,
                                        $totalRows,
                                    ])); ?>
                                </p>
                            </div>
                        <?php } ?>

                        <?php if (empty($leads)) { ?>
                            <p class="text-center text-muted tw-py-8 tw-mb-0">
                                <?= e(_l('siba_leads_failed_empty')); ?>
                            </p>
                        <?php } else { ?>
                        <?php if (!empty($restore_stages)) { ?>
                            <?= form_open($pageUrl($page), ['id' => 'siba-failed-leads-restore']); ?>
                            <div class="tw-flex tw-items-end tw-flex-wrap tw-gap-2 tw-mb-3">
                                <div>
                                    <label for="restore_assigned"><?= e(_l('leads_dt_assigned')); ?></label>
                                    <select name="restore_assigned" id="restore_assigned" class="form-control" required>
                                        <option value=""><?= e(_l('dropdown_non_selected_tex')); ?></option>
                                        <?php foreach ($staff ?? [] as $member) { ?>
                                            <option value="<?= (int) $member['staffid']; ?>"><?= e($member['full_name']); ?></option>
                                        <?php } ?>
                                    </select>
                                </div>
                                <div>
                                    <label for="restore_status"><?= e(_l('siba_leads_failed_restore_stage')); ?></label>
                                    <select name="restore_status" id="restore_status" class="form-control" required>
                                        <option value=""><?= e(_l('dropdown_non_selected_tex')); ?></option>
                                        <?php foreach ($restore_stages as $stage) { ?>
                                            <option value="<?= (int) $stage['id']; ?>"><?= e($stage['name']); ?></option>
                                        <?php } ?>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary" disabled>
                                    <?= e(_l('siba_leads_failed_restore_selected')); ?>
                                </button>
                            </div>
                        <?php } ?>
                        <div class="table-responsive">
                            <table class="table table-striped table-siba-failed-leads" id="siba-failed-leads-table">
                                <thead>
                                    <tr>
                                        <?php if (!empty($restore_stages)) { ?>
                                            <th scope="col">
                                                <input type="checkbox" id="siba-failed-leads-select-page"
                                                       aria-label="<?= e(_l('siba_leads_failed_select_page')); ?>">
                                            </th>
                                        <?php } ?>
                                        <th>#</th>
                                        <th><?= _l('leads_dt_name'); ?></th>
                                        <th><?= _l('lead_add_edit_phonenumber'); ?></th>
                                        <th><?= _l('leads_dt_assigned'); ?></th>
                                        <th><?= _l('siba_leads_failure_reason'); ?></th>
                                        <th><?= _l('siba_leads_outcome_how'); ?></th>
                                        <th><?= _l('siba_leads_outcome_by'); ?></th>
                                        <th><?= _l('siba_leads_outcome_at'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($leads as $row) { ?>
                                            <tr>
                                                <?php if (!empty($restore_stages)) { ?>
                                                    <td>
                                                        <input type="checkbox" name="lead_ids[]" value="<?= (int) $row['id']; ?>"
                                                               aria-label="<?= e(_l('siba_leads_failed_select_lead', [(int) $row['id']])); ?>">
                                                    </td>
                                                <?php } ?>
                                                <td>
                                                    <a href="<?= admin_url('leads/index/' . (int) $row['id']); ?>"
                                                       onclick="init_lead(<?= (int) $row['id']; ?>); return false;">
                                                        #<?= (int) $row['id']; ?>
                                                    </a>
                                                </td>
                                                <td>
                                                    <a href="<?= admin_url('leads/index/' . (int) $row['id']); ?>"
                                                       onclick="init_lead(<?= (int) $row['id']; ?>); return false;">
                                                        <?= e($row['name'] ?? ''); ?>
                                                    </a>
                                                    <?php if (!empty($row['company'])) { ?>
                                                        <div class="text-muted"><?= e($row['company']); ?></div>
                                                    <?php } ?>
                                                </td>
                                                <td dir="ltr"><?= e($row['phonenumber'] ?? '—'); ?></td>
                                                <td>
                                                    <?php
                                                    $assignedId = (int) ($row['assigned'] ?? 0);
                                                    echo $assignedId > 0 ? e(get_staff_full_name($assignedId)) : e(_l('siba_leads_unassigned'));
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php if (!empty($row['reason_title'])) { ?>
                                                        <span class="label"
                                                              style="background:<?= e($row['reason_color'] ?: '#6b7280'); ?>;">
                                                            <?= e($row['reason_title']); ?>
                                                        </span>
                                                    <?php } else { ?>
                                                        —
                                                    <?php } ?>
                                                    <?php if (!empty($row['siba_failure_description'])) { ?>
                                                        <div class="text-muted tw-text-xs tw-mt-1.5 tw-whitespace-pre-line siba-lead-fail-desc" style="max-width: 280px;" title="<?= e($row['siba_failure_description']); ?>">
                                                            <i class="fa-regular fa-comment-dots text-danger"></i> <?= e($row['siba_failure_description']); ?>
                                                        </div>
                                                    <?php } ?>
                                                </td>
                                                <td><?= e(siba_leads_outcome_how_label($row['siba_outcome_how'] ?? '')); ?></td>
                                                <td>
                                                    <?php
                                                    $byId = (int) ($row['siba_outcome_by'] ?? 0);
                                                    echo $byId > 0 ? e(get_staff_full_name($byId)) : e(_l('system_default_string'));
                                                    ?>
                                                </td>
                                                <td dir="ltr">
                                                    <?php
                                                    $at = (string) ($row['siba_outcome_at'] ?? '');
                                                    $jalaliAt = function_exists('siba_leads_jalali_datetime')
                                                        ? siba_leads_jalali_datetime($at)
                                                        : '';
                                                    echo $jalaliAt !== '' ? e($jalaliAt) : '—';
                                                    ?>
                                                </td>
                                            </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if (!empty($restore_stages)) { ?>
                            <?= form_close(); ?>
                        <?php } ?>

                        <?php if ($totalPages > 1) { ?>
                            <?php
                            $window = 2;
                            $start = max(1, $page - $window);
                            $end = min($totalPages, $page + $window);
                            ?>
                            <div class="tw-flex tw-items-center tw-justify-between tw-flex-wrap tw-gap-3 tw-mt-4">
                                <p class="text-muted tw-mb-0">
                                    <?= e(_l('siba_leads_failed_page_of', [$page, $totalPages])); ?>
                                </p>
                                <ul class="pagination tw-mb-0">
                                    <li class="<?= $page <= 1 ? 'disabled' : ''; ?>">
                                        <?php if ($page <= 1) { ?>
                                            <span>«</span>
                                        <?php } else { ?>
                                            <a href="<?= e($pageUrl($page - 1)); ?>" rel="prev">«</a>
                                        <?php } ?>
                                    </li>
                                    <?php if ($start > 1) { ?>
                                        <li><a href="<?= e($pageUrl(1)); ?>">1</a></li>
                                        <?php if ($start > 2) { ?>
                                            <li class="disabled"><span>…</span></li>
                                        <?php } ?>
                                    <?php } ?>
                                    <?php for ($n = $start; $n <= $end; $n++) { ?>
                                        <li class="<?= $n === $page ? 'active' : ''; ?>">
                                            <?php if ($n === $page) { ?>
                                                <span aria-current="page"><?= (int) $n; ?></span>
                                            <?php } else { ?>
                                                <a href="<?= e($pageUrl($n)); ?>"><?= (int) $n; ?></a>
                                            <?php } ?>
                                        </li>
                                    <?php } ?>
                                    <?php if ($end < $totalPages) { ?>
                                        <?php if ($end < $totalPages - 1) { ?>
                                            <li class="disabled"><span>…</span></li>
                                        <?php } ?>
                                        <li><a href="<?= e($pageUrl($totalPages)); ?>"><?= (int) $totalPages; ?></a></li>
                                    <?php } ?>
                                    <li class="<?= $page >= $totalPages ? 'disabled' : ''; ?>">
                                        <?php if ($page >= $totalPages) { ?>
                                            <span>»</span>
                                        <?php } else { ?>
                                            <a href="<?= e($pageUrl($page + 1)); ?>" rel="next">»</a>
                                        <?php } ?>
                                    </li>
                                </ul>
                            </div>
                        <?php } ?>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
<script>
$(function () {
    if (typeof window.siba_leads_init_failed_jalali_filters === 'function') {
        window.siba_leads_init_failed_jalali_filters();
    }

    var $restore = $('#siba-failed-leads-restore');
    var $selectPage = $restore.find('#siba-failed-leads-select-page');
    var $leads = $restore.find('input[name="lead_ids[]"]');
    var $stage = $restore.find('#restore_status');
    var $assignee = $restore.find('#restore_assigned');
    function updateSelection() {
        var selected = $leads.filter(':checked').length;
        $selectPage.prop('checked', selected === $leads.length)
            .prop('indeterminate', selected > 0 && selected < $leads.length);
        $restore.find('button[type="submit"]').prop('disabled', selected === 0 || !$stage.val() || !$assignee.val());
    }

    $selectPage.on('change', function () {
        $leads.prop('checked', this.checked);
        updateSelection();
    });
    $leads.on('change', updateSelection);
    $stage.add($assignee).on('change', updateSelection);
    updateSelection();
});
</script>

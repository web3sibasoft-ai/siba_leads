<?php defined('BASEPATH') or exit('No direct script access allowed');init_head(); ?>
<div id="wrapper"><div class="content siba-sales-targets" dir="rtl">
<link rel="stylesheet" href="<?= module_dir_url('siba_leads','assets/css/sales-targets.css?v=1.2.4-release') ?>">
<div class="sst-head"><div><h2><?= e($title) ?></h2><p class="sst-muted">فروش خالص تأییدشده، پس از تخفیف و برگشت و بدون مالیات · مبالغ به ریال</p></div><?php if(siba_leads_can_view_reports()): ?><a class="btn btn-default" href="<?= admin_url('siba_leads/reports') ?>">گزارش‌های سرنخ</a><?php endif; ?></div>
<section class="sst-card sst-filter"><form method="get" class="sst-controls"><div><label for="sales-month">ماه شمسی</label><div class="sst-month"><input id="sales-month" data-first-day="<?= e($period['start']) ?>" class="form-control" name="month" autocomplete="off" aria-label="ماه گزارش" dir="ltr" value="<?= e($period['month']) ?>" placeholder="1405/08" pattern="[۰-۹٠-٩0-9]{4}/[۰-۹٠-٩0-9]{2}"><button type="button" id="sales-month-open" aria-label="انتخاب ماه گزارش"><i class="fa-regular fa-calendar" aria-hidden="true"></i></button></div></div><button class="btn btn-primary">نمایش گزارش</button><span class="sst-muted"><?= (int)$period['remaining_days'] ?> روز تا پایان ماه</span></form></section>
<?php $this->load->view('siba_leads/reports/sales_performance',['access'=>$access,'period'=>$period,'summary'=>$summary,'chart'=>$chart]); ?>
<?php if($access['can_configure']): ?>
<details class="sst-card sst-settings"><summary>تنظیمات گزارش</summary>
<?php echo form_open(admin_url('siba_leads/sales_targets')); ?><input type="hidden" name="intent" value="settings"><input type="hidden" name="month" value="<?= e($period['month']) ?>">
<div class="sst-settings-grid"><div><label for="sales-department">دپارتمان فروش</label><select id="sales-department" name="department" class="form-control"><?php foreach($departments as $d): ?><option value="<?= (int)$d['departmentid'] ?>" <?= (int)$d['departmentid']===$department?'selected':'' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
<div><label>سرپرستان فروش</label><div id="sales-supervisors" class="sst-supervisor-list" role="group" aria-label="سرپرستان فروش"><?php foreach($supervisor_choices as $s): ?><label><input type="checkbox" name="supervisors[]" value="<?= (int)$s['staffid'] ?>" <?= in_array((int)$s['staffid'],$supervisors,true)?'checked':'' ?>><span><?= e(trim($s['firstname'].' '.$s['lastname'])) ?></span></label><?php endforeach; ?></div><small class="sst-muted">مشاهده عملکرد تیم و تعیین هدف‌های ماهانه</small></div></div><button class="btn btn-primary">ذخیره تنظیمات گزارش</button><?php echo form_close(); ?></details>
<?php endif; ?>
<?php if($access['can_view_all']): ?>
<?php echo form_open(admin_url('siba_leads/sales_targets')); ?><input type="hidden" name="month" value="<?= e($period['month']) ?>">
<section class="sst-card"><div class="sst-toolbar"><div><h4>عملکرد کارشناسان تیم فروش</h4><span class="sst-muted">هدف‌ها و عملکرد ماه انتخاب‌شده</span></div><button class="btn btn-primary">ذخیره هدف‌های ماهانه</button></div>
<p class="sst-muted sst-explanation">مبالغ به ریال و بر مبنای فروش خالص تأییدشده است. برگشت فروش از دورهٔ فروش اصلی کسر می‌شود. فقط فاکتورهای ریالی و تومانی در جمع فروش لحاظ شده‌اند.</p>
<?php if(!empty($rows[0]['ambiguous_invoices'])): ?><p class="alert alert-warning"><?= (int)$rows[0]['ambiguous_invoices'] ?> فاکتور با صاحب فروش متفاوت به چند سفارش متصل است؛ برای جلوگیری از محاسبه تکراری، تا بررسی مدیر در جمع فروش منظور نشده است.</p><?php endif; ?><div class="sst-table-wrap"><table class="sst-table"><thead><tr><th>کارشناس</th><th>تعداد فاکتور</th><th>فروش از سرنخ</th><th>فروش مشتری فعلی</th><th>جمع فروش</th><th>هدف ماهانه (ریال)</th><th>تحقق هدف</th><th>باقی‌مانده هدف</th><th>فروش روزانه لازم</th></tr></thead><tbody>
<?php foreach($rows as $row): ?><tr><td><?= e($row['name']) ?><?= !$row['active']?'<small>غیرفعال</small>':'' ?></td><td><?= (int)$row['count'] ?></td><td><?= number_format($row['lead_sales']) ?></td><td><?= number_format($row['customer_sales']) ?></td><td><strong><?= number_format($row['sales']) ?></strong></td><td><?php if($can_manage&&$row['active']): ?><input class="form-control sst-money" aria-label="هدف ماهانه <?= e($row['name']) ?> به ریال" name="targets[<?= (int)$row['staff_id'] ?>]" inputmode="numeric" value="<?= number_format($row['target'],0,'.',',') ?>"><?php else: ?><?= number_format($row['target']) ?><?php endif; ?></td><td><?= $row['achievement']===null?'هدف ثبت نشده':number_format($row['achievement'],1).'٪' ?><span class="sst-progress"><i style="width:<?= min(100,max(0,(float)$row['achievement'])) ?>%"></i></span></td><td><?= number_format($row['remaining']) ?></td><td><?= $row['target']<=0?'—':($row['remaining']<=0?'هدف محقق شد':($row['daily']===null?'ماه پایان یافته':number_format($row['daily']).' ریال')) ?></td></tr><?php endforeach; ?>
<?php if(!$rows): ?><tr><td colspan="9">کارشناسی برای دپارتمان انتخاب‌شده ثبت نشده است.</td></tr><?php endif; ?>
</tbody></table></div></section><?php echo form_close(); ?><?php endif; ?>
<?php
$orders = $orders ?? [];
siba_leads_ensure_jalali_helpers();
siba_license_ensure_jdf_helper();
?>
<section class="sst-card">
  <div class="sst-toolbar">
    <div>
      <h4>سفارش‌های دخیل در محاسبه</h4>
      <span class="sst-muted">تمام فاکتور/سفارش‌های فروش خالص تأییدشده که در جمع این ماه لحاظ شده‌اند · <?= count($orders) ?> مورد</span>
    </div>
  </div>
  <div class="sst-table-wrap"><table class="sst-table" style="min-width:900px">
    <thead>
      <tr>
        <th>سفارش</th>
        <th>فاکتور</th>
        <?php if (!empty($access['can_view_all'])): ?><th>کارشناس</th><?php endif; ?>
        <th>منبع</th>
        <th>مبلغ خالص (ریال)</th>
        <th>تاریخ فروش</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($orders as $order):
        $orderId = (int) ($order['order_id'] ?? 0);
        $invoiceId = (int) ($order['invoice_id'] ?? 0);
        $orderUrl = ($orderId > 0 && $invoiceId > 0)
            ? admin_url('siba_license/order_factor/' . $orderId . '/' . $invoiceId)
            : '';
        $soldDay = substr((string) ($order['sold_at'] ?? ''), 0, 10);
        $soldJalali = $soldDay !== '' ? jdate('Y/m/d', strtotime($soldDay), '', 'Asia/Tehran', 'en') : '—';
        $invoiceLabel = $order['formatted_number'] !== '' ? $order['formatted_number'] : ('#' . $invoiceId);
    ?>
      <tr>
        <td><?php if ($orderUrl !== ''): ?><a href="<?= e($orderUrl) ?>" target="_blank" rel="noopener">#<?= $orderId ?></a><?php else: ?>#<?= $orderId ?: '—' ?><?php endif; ?></td>
        <td><?php if ($orderUrl !== ''): ?><a href="<?= e($orderUrl) ?>" target="_blank" rel="noopener"><?= e($invoiceLabel) ?></a><?php else: ?><?= e($invoiceLabel) ?><?php endif; ?></td>
        <?php if (!empty($access['can_view_all'])): ?><td><?= e($order['staff_name']) ?></td><?php endif; ?>
        <td><?= ($order['source'] ?? '') === 'lead' ? 'از سرنخ' : 'مشتری فعلی' ?></td>
        <td><strong><?= number_format((float) $order['amount']) ?></strong></td>
        <td dir="ltr"><?= e($soldJalali) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$orders): ?>
      <tr><td colspan="<?= !empty($access['can_view_all']) ? 6 : 5 ?>">سفارشی در محاسبه این ماه یافت نشد.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
</section>
</div></div><?php init_tail(); ?><script src="<?= module_dir_url('siba_leads','assets/js/sales-targets.js?v=1.2.4-release') ?>"></script></body></html>

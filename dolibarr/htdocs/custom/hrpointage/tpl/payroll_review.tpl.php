<?php
declare(strict_types=1);
/** @var array<string,mixed> $paymentReview Confirmed server-calculated proposal. */
/** @var string $today Current ISO date. */
/** @var Conf $conf Configuration. */
'@phan-var-force array<string,mixed> $paymentReview';
'@phan-var-force string $today';
'@phan-var-force Conf $conf';
/** @var string $start First date. */
/** @var string $end Last date. */
'@phan-var-force string $start';
'@phan-var-force string $end';
?>
<section class="hr-panel hr-payment-review" id="hr-payment-review" aria-labelledby="hr-payment-title">
    <h2 id="hr-payment-title"><?= hrText('HRReviewPayment') ?></h2>
    <p><?= hrEsc($paymentReview['start']) ?> → <?= hrEsc($paymentReview['end']) ?></p>
    <p><strong><?= hrText('AccountToDebit') ?> :</strong> <?= hrEsc($paymentReview['account']->ref.' — '.$paymentReview['account']->label) ?> (<?= hrEsc($paymentReview['account']->currency_code) ?>)</p>
    <p><strong><?= hrText('PaymentMode') ?> :</strong> <?= hrEsc($paymentReview['account']->mode_label) ?></p>
    <p class="hr-subtle"><?= hrText($paymentReview['total'] > 0 ? 'HRPaymentRecordingHelp' : 'HRZeroSettlementHelp') ?></p>
    <?php if ($paymentReview['skipped']): ?>
        <div class="hr-notice"><div><strong><?= hrText('HRPaymentSkipped') ?></strong><ul><?php foreach ($paymentReview['skipped'] as $skipped): ?><li><?= hrEsc($skipped['name']) ?> — <?= hrText($skipped['reason']) ?></li><?php endforeach; ?></ul></div></div>
    <?php endif; ?>
    <?php if ($paymentReview['people']): ?>
        <div class="hr-scroll hr-payroll-table"><table><thead><tr><th><?= hrText('HREmployee') ?></th><th><?= hrText('HRSalaryBeforeAdvances') ?></th><th><?= hrText('HRAdvancesDeducted') ?></th><th><?= hrText('HRAmountToPay') ?> (<?= hrEsc($conf->currency) ?>)</th></tr></thead><tbody><?php foreach ($paymentReview['people'] as $person): ?><tr><th scope="row"><?= hrEsc($person['name']) ?></th><td><?= price($person['earnings']) ?></td><td><?= price($person['advance_amount']) ?></td><td><?= price($person['amount']) ?></td></tr><?php endforeach; ?></tbody><tfoot><tr><th colspan="3"><?= hrText('HRTotalDebit') ?></th><td class="hr-amount"><?= price($paymentReview['total']) ?></td></tr></tfoot></table></div>
        <form method="post" class="hr-form hr-payment-confirm">
            <?php hrPaymentFields((int) $paymentReview['employee'], 'confirmpay'); ?>
            <input type="hidden" name="fingerprint" value="<?= hrEsc($paymentReview['fingerprint']) ?>">
            <div class="hr-fields"><label><?= hrText('HRPaymentDate') ?><input type="date" name="payment_date" value="<?= hrEsc($today) ?>" max="<?= hrEsc($today) ?>" required></label><label><?= hrText('HRPaymentReference') ?><input name="payment_reference" maxlength="50"></label></div>
            <label class="hr-check"><input type="checkbox" name="confirm_debit" value="1" required> <?= hrText($paymentReview['total'] > 0 ? 'HRConfirmDebit' : 'HRConfirmRecovery') ?></label>
            <div class="hr-form-footer"><a class="hr-btn" href="<?= hrUrl(['from' => $start, 'to' => $end]) ?>"><?= hrText('Cancel') ?></a><button class="hr-btn hr-primary" type="submit"><?= hrText($paymentReview['total'] > 0 ? 'HRConfirmPayment' : 'HRSettleAdvance') ?> · <?= price($paymentReview['total']) ?> <?= hrEsc($conf->currency) ?></button></div>
        </form>
    <?php else: ?><p class="hr-notice"><?= hrText('HRNothingToPay') ?></p><?php endif; ?>
</section>

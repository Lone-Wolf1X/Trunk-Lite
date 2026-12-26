<?php
declare(strict_types=1);

function render_order_workflow_stepper(array $order): void
{
    $orderStatus = (string) ($order['order_status'] ?? 'pending');
    $payStatus = (string) ($order['payment_status'] ?? 'awaiting_proof');
    $isPayFirst = ($order['payment_type'] ?? 'pay_first') === 'pay_first';

    if (in_array($orderStatus, ['cancelled', 'rto'], true)) {
        ?>
        <div class="alert alert-danger py-2 px-3 rounded-3 mb-0 d-flex align-items-center justify-content-between small">
          <span>
            <i class="bi bi-x-octagon-fill me-1"></i>
            <strong><?= e(strtoupper($orderStatus)) ?></strong>
            <?php if (!empty($order['cancellation_reason'])): ?>
              — <?= e($order['cancellation_reason']) ?>
            <?php endif; ?>
          </span>
          <?php if (!empty($order['cancelled_at'])): ?>
            <span class="text-muted"><?= e(date('M d, H:i', strtotime((string) $order['cancelled_at']))) ?></span>
          <?php endif; ?>
        </div>
        <?php
        return;
    }

    $payDone = !$isPayFirst || $payStatus === 'verified';
    $steps = [
        ['key' => 'payment',    'label' => $isPayFirst ? 'Payment' : 'COD', 'done' => $payDone,                                                   'active' => !$payDone],
        ['key' => 'confirmed',  'label' => 'Confirm',                       'done' => in_array($orderStatus, ['confirmed', 'packed', 'dispatched', 'delivered'], true), 'active' => $payDone && $orderStatus === 'pending'],
        ['key' => 'packed',     'label' => 'Pack',                          'done' => in_array($orderStatus, ['packed', 'dispatched', 'delivered'], true),              'active' => $orderStatus === 'confirmed'],
        ['key' => 'dispatched', 'label' => 'Dispatch',                      'done' => in_array($orderStatus, ['dispatched', 'delivered'], true),                        'active' => $orderStatus === 'packed'],
        ['key' => 'delivered',  'label' => 'Deliver',                       'done' => $orderStatus === 'delivered',                                                      'active' => $orderStatus === 'dispatched'],
    ];
    ?>
    <div class="trunk-order-stepper d-flex flex-wrap gap-2">
      <?php foreach ($steps as $idx => $s):
        $cls = $s['done']
            ? 'bg-success bg-opacity-10 border-success text-success'
            : ($s['active'] ? 'border-primary bg-primary bg-opacity-10 text-primary shadow-sm' : 'bg-light text-muted');
      ?>
        <div class="flex-fill rounded-3 border px-2 py-2 text-center <?= $cls ?>" style="min-width:90px;">
          <div class="d-flex align-items-center justify-content-center gap-1 small fw-bold">
            <?php if ($s['done']): ?>
              <i class="bi bi-check-circle-fill"></i>
            <?php elseif ($s['active']): ?>
              <i class="bi bi-arrow-right-circle-fill"></i>
            <?php else: ?>
              <span class="opacity-75"><?= $idx + 1 ?>.</span>
            <?php endif; ?>
            <span><?= e($s['label']) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php
}

function render_dynamic_order_action_panel(
    array $order,
    array $couriers,
    string $formAction,
    bool $justVerified = false
): void {
    $oid = (int) $order['order_id'];
    $orderStatus = (string) ($order['order_status'] ?? 'pending');
    $payStatus = (string) ($order['payment_status'] ?? 'awaiting_proof');
    $isPayFirst = ($order['payment_type'] ?? 'pay_first') === 'pay_first';
    $needsPayVerify = $isPayFirst && $payStatus !== 'verified';

    $isClosed = in_array($orderStatus, ['delivered', 'cancelled', 'rto'], true);

    if ($isClosed): ?>
      <div class="rounded-4 border p-3 bg-light">
        <div class="d-flex align-items-center gap-2 fw-bold small mb-1 <?= $orderStatus === 'delivered' ? 'text-success' : 'text-danger' ?>">
          <i class="bi <?= $orderStatus === 'delivered' ? 'bi-patch-check-fill' : 'bi-x-circle-fill' ?>"></i>
          <span>Order <?= e(ucfirst($orderStatus)) ?></span>
        </div>
        <?php if (!empty($order['courier_name']) || !empty($order['tracking_code'])): ?>
          <div class="small text-muted">
            Courier: <strong><?= e($order['courier_name'] ?? '—') ?></strong> &middot;
            Tracking: <code><?= e($order['tracking_code'] ?? '—') ?></code>
            <?php if (!empty($order['tracking_url'])): ?>
              &middot; <a href="<?= e($order['tracking_url']) ?>" target="_blank" rel="noopener">Track &rarr;</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if ($orderStatus === 'delivered' && !empty($order['delivered_at'])): ?>
          <div class="small text-muted mt-1">Delivered: <?= e(date('M d, Y H:i', strtotime((string) $order['delivered_at']))) ?> &middot; Seller earnings credited.</div>
        <?php endif; ?>
      </div>
      <?php if ($orderStatus === 'delivered'): ?>
        <details class="mt-2">
          <summary class="small text-muted" style="cursor:pointer;">Return / RTO Options</summary>
          <form method="post" action="<?= e($formAction) ?>" class="mt-2 p-3 border rounded-3 bg-white d-grid gap-2">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_order">
            <input type="hidden" name="order_id" value="<?= $oid ?>">
            <input type="hidden" name="order_status" value="rto">
            <label class="form-label small fw-semibold mb-0">RTO / Return Reason *</label>
            <input type="text" name="note" required placeholder="Customer returned / refused parcel..." class="form-control form-control-sm rounded-3">
            <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill">Mark Returned (RTO)</button>
          </form>
        </details>
      <?php endif; ?>
      <?php return;
    endif;

    // Determine primary next step & contextual fields
    $nextStatus = 'confirmed';
    $cardTitle = 'Confirm Order';
    $cardBadge = 'Step 2 · Action Required';
    $cardHint = 'Confirming sends Push + SMS notifications to Customer & notifies Seller to pack.';
    $cardTheme = $justVerified ? 'border-success bg-success bg-opacity-10' : 'border-primary bg-primary bg-opacity-10';
    $btnClass = 'btn-success';
    $btnLabel = 'Confirm Order & Notify Customer';

    if ($needsPayVerify) {
        $nextStatus = 'wait_payment';
        $cardTitle = 'Awaiting Payment Verification';
        $cardBadge = 'Step 1 · Verify Proof First';
        $cardHint = 'Verify the payment proof on the left first. Once verified, you will be pushed straight to Confirm Order.';
        $cardTheme = 'border-warning bg-warning bg-opacity-10';
    } elseif ($orderStatus === 'confirmed') {
        $nextStatus = 'packed';
        $cardTitle = 'Mark Order as Packed';
        $cardBadge = 'Step 3 · Ready to Pack';
        $cardHint = 'Confirm items are packed and ready before courier dispatch fields unlock.';
        $cardTheme = 'border-info bg-info bg-opacity-10';
        $btnClass = 'btn-trunk';
        $btnLabel = 'Mark as Packed';
    } elseif ($orderStatus === 'packed') {
        $nextStatus = 'dispatched';
        $cardTitle = 'Dispatch via Courier';
        $cardBadge = 'Step 4 · Courier & Tracking';
        $cardHint = 'Enter courier partner and tracking ID to dispatch and notify customer.';
        $cardTheme = 'border-primary bg-primary bg-opacity-10';
        $btnClass = 'btn-primary';
        $btnLabel = 'Dispatch Order & Send Tracking';
    } elseif ($orderStatus === 'dispatched') {
        $nextStatus = 'delivered';
        $cardTitle = 'Complete Delivery';
        $cardBadge = 'Step 5 · In Transit';
        $cardHint = 'Mark delivered once courier confirms handover (automatically credits seller earnings).';
        $cardTheme = 'border-success bg-success bg-opacity-10';
        $btnClass = 'btn-success';
        $btnLabel = 'Mark as Delivered';
    }
    ?>
    <div class="rounded-4 border p-3 <?= $cardTheme ?> <?= $justVerified ? 'trunk-pulse-highlight' : '' ?>">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
        <span class="small fw-bold text-uppercase" style="letter-spacing:.06em;"><?= e($cardBadge) ?></span>
        <?php if ($justVerified): ?>
          <span class="badge bg-success rounded-pill"><i class="bi bi-check2-all me-1"></i>Payment Verified! Next: Confirm</span>
        <?php endif; ?>
      </div>
      <div class="fw-bold fs-6 mb-1"><?= e($cardTitle) ?></div>
      <p class="small text-muted mb-3"><?= e($cardHint) ?></p>

      <?php if ($needsPayVerify): ?>
        <?php if ($payStatus === 'under_verification'): ?>
          <div class="small fw-semibold text-primary">
            <i class="bi bi-arrow-left-circle me-1"></i>Inspect the payment screenshot on the left and click <strong>Verify Payment</strong> or <strong>Verify &amp; Confirm Order</strong>.
          </div>
        <?php else: ?>
          <div class="d-flex flex-wrap gap-2">
            <form method="post" action="<?= e($formAction) ?>" class="m-0" onsubmit="return confirm('No payment proof uploaded yet. Confirm payment &amp; order anyway?');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="confirm_payment_direct">
              <input type="hidden" name="order_id" value="<?= $oid ?>">
              <button type="submit" class="btn btn-outline-success btn-sm rounded-pill">
                <i class="bi bi-shield-check me-1"></i>Confirm Payment &amp; Order Directly
              </button>
            </form>
          </div>
        <?php endif; ?>
      <?php else: ?>
        <form method="post" action="<?= e($formAction) ?>" class="d-grid gap-2">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_order">
          <input type="hidden" name="order_id" value="<?= $oid ?>">
          <input type="hidden" name="order_status" value="<?= e($nextStatus) ?>">

          <?php if ($nextStatus === 'confirmed'): ?>
            <input type="text" name="note" placeholder="Confirmation note for seller/audit (optional)" class="form-control form-control-sm rounded-3 bg-white">
          <?php elseif ($nextStatus === 'packed'): ?>
            <input type="text" name="note" placeholder="Packaging note (e.g. 1 parcel, gift wrapped)" class="form-control form-control-sm rounded-3 bg-white">
          <?php elseif ($nextStatus === 'dispatched'): ?>
            <div class="row g-2">
              <div class="col-md-6">
                <label class="form-label small fw-semibold mb-1">Courier Partner *</label>
                <select name="courier_name" class="form-select form-select-sm rounded-3 bg-white" required>
                  <option value="">-- Select Courier --</option>
                  <?php foreach ($couriers as $slug => $c): ?>
                    <option value="<?= e($slug) ?>" <?= (($order['courier_name'] ?? '') === $slug || ($order['courier_name'] ?? '') === $c['name']) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label small fw-semibold mb-1">Tracking ID / AWB *</label>
                <input type="text" name="tracking_code" value="<?= e($order['tracking_code'] ?? '') ?>" placeholder="e.g. PTH-99281" required class="form-control form-control-sm rounded-3 bg-white">
              </div>
              <div class="col-md-7">
                <label class="form-label small fw-semibold mb-1">Tracking Link (auto-built if blank)</label>
                <input type="url" name="tracking_url" value="<?= e($order['tracking_url'] ?? '') ?>" placeholder="https://..." class="form-control form-control-sm rounded-3 bg-white">
              </div>
              <div class="col-md-5">
                <label class="form-label small fw-semibold mb-1">ETA Date</label>
                <input type="date" name="delivery_estimate" value="<?= e($order['delivery_estimate'] ?? '') ?>" class="form-control form-control-sm rounded-3 bg-white">
              </div>
            </div>
            <input type="text" name="note" placeholder="Dispatch remark (optional)" class="form-control form-control-sm rounded-3 bg-white">
          <?php elseif ($nextStatus === 'delivered'): ?>
            <?php if (!empty($order['courier_name']) || !empty($order['tracking_code'])): ?>
              <div class="small bg-white border rounded-3 px-2 py-1 d-flex flex-wrap justify-content-between gap-2">
                <span><strong><?= e($order['courier_name'] ?? '') ?></strong> · <code><?= e($order['tracking_code'] ?? '') ?></code></span>
                <?php if (!empty($order['tracking_url'])): ?>
                  <a href="<?= e($order['tracking_url']) ?>" target="_blank" rel="noopener">Open Tracking &rarr;</a>
                <?php endif; ?>
              </div>
            <?php endif; ?>
            <input type="text" name="note" placeholder="Delivery handover note (e.g. Received by customer)" class="form-control form-control-sm rounded-3 bg-white">
          <?php endif; ?>

          <button type="submit" class="btn <?= $btnClass ?> btn-sm rounded-pill fw-semibold">
            <?= e($btnLabel) ?> <i class="bi bi-arrow-right ms-1"></i>
          </button>
        </form>
      <?php endif; ?>
    </div>

    <?php
    $allowedTransitions = [
        'pending'    => ['confirmed', 'packed', 'cancelled'],
        'confirmed'  => ['packed', 'dispatched', 'cancelled'],
        'packed'     => ['dispatched', 'cancelled'],
        'dispatched' => ['delivered', 'rto', 'cancelled'],
    ];
    $allowedNext = $allowedTransitions[$orderStatus] ?? [];
    if ($allowedNext):
    ?>
      <details class="mt-2">
        <summary class="small text-muted fw-semibold" style="cursor:pointer;">
          <i class="bi bi-sliders me-1"></i>Other Status Actions / Cancel
        </summary>
        <form method="post" action="<?= e($formAction) ?>" class="mt-2 p-3 border rounded-3 bg-light d-grid gap-2 js-dynamic-order-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_order">
          <input type="hidden" name="order_id" value="<?= $oid ?>">

          <div>
            <label class="form-label small fw-semibold mb-1">Change Status To</label>
            <select name="order_status" class="form-select form-select-sm rounded-3 js-status-select">
              <?php foreach ($allowedNext as $st): ?>
                <option value="<?= e($st) ?>" <?= $st === $nextStatus ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="js-dispatch-fields d-none d-grid gap-2">
            <div class="row g-2">
              <div class="col-md-6">
                <label class="form-label small fw-semibold mb-1">Courier *</label>
                <select name="courier_name" class="form-select form-select-sm rounded-3 js-dispatch-req">
                  <option value="">-- Select Courier --</option>
                  <?php foreach ($couriers as $slug => $c): ?>
                    <option value="<?= e($slug) ?>" <?= (($order['courier_name'] ?? '') === $slug || ($order['courier_name'] ?? '') === $c['name']) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label small fw-semibold mb-1">Tracking Code *</label>
                <input type="text" name="tracking_code" value="<?= e($order['tracking_code'] ?? '') ?>" class="form-control form-control-sm rounded-3 js-dispatch-req">
              </div>
            </div>
            <div class="row g-2">
              <div class="col-md-7">
                <input type="url" name="tracking_url" value="<?= e($order['tracking_url'] ?? '') ?>" placeholder="Tracking URL (optional)" class="form-control form-control-sm rounded-3">
              </div>
              <div class="col-md-5">
                <input type="date" name="delivery_estimate" value="<?= e($order['delivery_estimate'] ?? '') ?>" class="form-control form-control-sm rounded-3">
              </div>
            </div>
          </div>

          <div>
            <label class="form-label small fw-semibold mb-1 js-note-label">Note (optional)</label>
            <input type="text" name="note" placeholder="Enter note or reason..." class="form-control form-control-sm rounded-3 js-note-input">
          </div>

          <button type="submit" class="btn btn-dark btn-sm rounded-pill">Apply Action</button>
        </form>
      </details>
    <?php endif;
}

function render_dynamic_order_scripts(): void
{
    ?>
    <style>
      .trunk-pulse-highlight {
        box-shadow: 0 0 0 4px rgba(25, 135, 84, 0.22);
        transition: box-shadow .3s ease;
      }
    </style>
    <script>
      document.addEventListener('DOMContentLoaded', () => {
        const syncForm = (form) => {
          const sel = form.querySelector('.js-status-select');
          if (!sel) return;
          const val = sel.value;
          const dispatchBox = form.querySelector('.js-dispatch-fields');
          const dispatchReqs = form.querySelectorAll('.js-dispatch-req');
          const noteLabel = form.querySelector('.js-note-label');
          const noteInput = form.querySelector('.js-note-input');
          const isDispatch = val === 'dispatched';
          const isCancelOrRto = val === 'cancelled' || val === 'rto';

          if (dispatchBox) dispatchBox.classList.toggle('d-none', !isDispatch);
          dispatchReqs.forEach(el => { el.required = isDispatch; });

          if (noteLabel && noteInput) {
            if (isCancelOrRto) {
              noteLabel.textContent = (val === 'cancelled' ? 'Cancellation Reason *' : 'Return (RTO) Reason *');
              noteInput.placeholder = 'Required reason for audit & customer notification...';
              noteInput.required = true;
            } else {
              noteLabel.textContent = 'Note (optional)';
              noteInput.placeholder = 'Optional note...';
              noteInput.required = false;
            }
          }
        };

        document.querySelectorAll('.js-dynamic-order-form').forEach(form => {
          syncForm(form);
          form.querySelector('.js-status-select')?.addEventListener('change', () => syncForm(form));
        });

        const focused = document.querySelector('.trunk-pulse-highlight');
        if (focused) {
          focused.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      });
    </script>
    <?php
}

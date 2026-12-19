@include('layouts.masterhead')

<div class="main-container">
    <div class="pd-ltr-20">
        <x-page-header
            title="Test Payment Checkout"
            subtitle="Initialize /api/payment/order/create, launch gateway checkout, and verify via /api/payment/webhook"
            icon="fas fa-shopping-cart" />

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <x-stat-card label="Sub Plans" :value="$subPlans->count()" icon="fas fa-layer-group" tone="indigo" />
            </div>
            <div class="col-md-4">
                <x-stat-card label="Offer Packages" :value="$offerPackages->count()" icon="fas fa-gift" tone="violet" />
            </div>
            <div class="col-md-4">
                <x-stat-card label="Active Templates" :value="$templates->count()" icon="fas fa-file-alt" tone="emerald" />
            </div>
        </div>

        <div class="row">
            <div class="col-lg-7 mb-30">
                <div class="card-box pd-20">
                    <form id="checkoutForm">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Payment Type *</label>
                            <select id="paymentTypeSelect" class="form-control" required>
                                <option value="subscription">Subscription (SubPlan)</option>
                                <option value="offer_sub">Offer Package</option>
                                <option value="template">Template</option>
                            </select>
                        </div>

                        <div class="mb-3" id="subPlanGroup">
                            <label class="form-label fw-bold">Select Sub Plan *</label>
                            <select id="subPlanSelect" class="form-control">
                                @forelse($subPlans as $sp)
                                    <option value="{{ $sp->string_id }}" data-amount="{{ $sp->amount }}">
                                        {{ $sp->plan->name ?? 'Plan' }} — {{ $sp->validity }} days — ₹{{ number_format($sp->amount, 2) }} ({{ $sp->string_id }})
                                    </option>
                                @empty
                                    <option value="">No Sub Plans available</option>
                                @endforelse
                            </select>
                        </div>

                        <div class="mb-3 d-none" id="offerPackageGroup">
                            <label class="form-label fw-bold">Select Offer Package *</label>
                            <select id="offerPackageSelect" class="form-control">
                                @forelse($offerPackages as $op)
                                    <option value="{{ $op->string_id }}" data-amount="{{ $op->trial_amount > 0 ? $op->trial_amount : $op->amount }}">
                                        {{ $op->plan->name ?? 'Plan' }} — {{ $op->validity }} days — ₹{{ number_format($op->amount, 2) }}
                                        @if($op->trial_days > 0) (Trial: ₹{{ number_format($op->trial_amount, 2) }} / {{ $op->trial_days }}d) @endif
                                        ({{ $op->string_id }})
                                    </option>
                                @empty
                                    <option value="">No Offer Packages available</option>
                                @endforelse
                            </select>
                        </div>

                        <div class="mb-3 d-none" id="templateGroup">
                            <label class="form-label fw-bold">Select Template *</label>
                            <select id="templateSelect" class="form-control">
                                @forelse($templates as $tpl)
                                    <option value="{{ $tpl->string_id }}" data-amount="{{ $tpl->amount }}">
                                        {{ $tpl->name }} — ₹{{ number_format($tpl->amount, 2) }} ({{ $tpl->string_id }})
                                    </option>
                                @empty
                                    <option value="">No Templates available</option>
                                @endforelse
                            </select>
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Name *</label>
                                <input type="text" id="custName" class="form-control" value="Test User" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Email *</label>
                                <input type="email" id="custEmail" class="form-control" value="test@example.com" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Phone *</label>
                                <input type="text" id="custNumber" class="form-control" value="9876543210" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Promo Code (Optional)</label>
                                <input type="text" id="promoCode" class="form-control" placeholder="e.g., SAVE20">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Seats</label>
                                <input type="number" id="seatsCount" class="form-control" value="1" min="1">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-bold">
                            <i class="fas fa-lock mr-2"></i>Pay Now (Initialize Checkout)
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-lg-5 mb-30">
                <div class="card-box pd-20 h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0"><i class="fas fa-terminal mr-2 text-secondary"></i>Flow Log</h5>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="clearLogBtn">Clear</button>
                    </div>
                    <pre id="checkoutLog" class="bg-dark text-light p-3 rounded" style="min-height: 360px; max-height: 460px; overflow: auto; font-size: 12px; white-space: pre-wrap;">Ready. Select an item and click "Pay Now".</pre>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- PhonePe AutoPay Modal (mirrors payment-gateway-kit PhonePe.tsx) -->
<div class="modal fade" id="phonepeQrModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #5f259f 0%, #6930ca 100%);">
                <div>
                    <h5 class="modal-title mb-0"><i class="fas fa-mobile-alt mr-2"></i>PhonePe AutoPay</h5>
                    <small style="opacity:0.85;">Verified Merchant • Secured by PhonePe</small>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <span id="phonepeAmountBadge" class="badge bg-light text-dark fs-6 px-3 py-2">₹0</span>
                    <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
                </div>
            </div>
            <div class="modal-body text-center p-4">
                <p id="phonepeInstruction" class="text-muted mb-3" style="font-size: 13px;">
                    Scan this QR code with any UPI app to set up AutoPay mandate
                </p>
                <div id="phonepeQrContainer" class="mb-3 d-flex justify-content-center"></div>
                <div id="phonepeUpiApps" class="d-flex flex-wrap justify-content-center gap-2 mb-3"></div>
                <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill mb-2" style="background:#fff7ed; border:1px solid #fed7aa; font-size:12px;">
                    <i class="far fa-clock text-warning"></i>
                    <span>Session expires in <strong id="phonepeTimer" class="text-danger">10:00</strong></span>
                </div>
                <div id="phonepePollStatus" class="small text-primary fw-bold mt-2">Waiting for payment confirmation...</div>
            </div>
        </div>
    </div>
</div>

@include('layouts.masterscript')
<script>
    const SCRIPT_STATUS = new Map();

    function loadPaymentScript(src) {
        if (SCRIPT_STATUS.has(src)) return SCRIPT_STATUS.get(src);

        const promise = new Promise((resolve) => {
            if (document.querySelector(`script[src="${src}"]`)) {
                resolve(true);
                return;
            }
            const script = document.createElement('script');
            script.src = src;
            script.onload = () => resolve(true);
            script.onerror = () => resolve(false);
            document.body.appendChild(script);
        });

        SCRIPT_STATUS.set(src, promise);
        return promise;
    }

    function appendLog(title, data) {
        const logEl = document.getElementById('checkoutLog');
        const ts = new Date().toLocaleTimeString();
        const body = data !== undefined ? '\n' + JSON.stringify(data, null, 2) : '';
        logEl.textContent += `\n[${ts}] ${title}${body}\n`;
        logEl.scrollTop = logEl.scrollHeight;
    }

    function callWebhook(payload) {
        appendLog('Calling /api/payment/webhook...', payload);
        if (window.showLoader) window.showLoader();

        return $.ajax({
            url: '/api/payment/webhook',
            method: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({ ...payload, isManual: 1 }),
        }).done((res) => {
            if (window.hideLoader) window.hideLoader();
            appendLog('Webhook Response:', res);

            if (res.success) {
                const extra = res.data?.is_trial ? ` (Trial: ${res.data.days} days)` : '';
                Swal.fire('Payment Successful', (res.msg || 'Purchase completed!') + extra, 'success');
            } else {
                showWebhookRetry(res.msg || 'Payment verification failed', payload);
            }
        }).fail((xhr) => {
            if (window.hideLoader) window.hideLoader();
            const msg = xhr.responseJSON?.msg || xhr.responseJSON?.message || 'Webhook verification failed';
            appendLog('Webhook Error:', xhr.responseJSON || xhr.statusText);
            showWebhookRetry(msg, payload);
        });
    }

    function showWebhookRetry(message, payload) {
        Swal.fire({
            title: 'Verification Pending',
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Retry Webhook',
            cancelButtonText: 'Close',
        }).then((result) => {
            if (result.isConfirmed) {
                callWebhook(payload);
            }
        });
    }

    async function startRazorpayCheckout(orderRes) {
        const loaded = await loadPaymentScript('https://checkout.razorpay.com/v1/checkout.js');
        if (!loaded || typeof window.Razorpay === 'undefined') {
            Swal.fire('Error', 'Razorpay SDK failed to load', 'error');
            return;
        }

        const options = {
            ...orderRes.data,
            handler: function (response) {
                appendLog('Razorpay Checkout Completed:', response);
                callWebhook({
                    transaction_id: response.razorpay_payment_id,
                    method: 'Razorpay',
                });
            },
            modal: {
                ondismiss: function () {
                    appendLog('Razorpay Checkout Closed by User');
                }
            }
        };

        const rzp = new window.Razorpay(options);
        rzp.open();
    }

    async function startCashfreeCheckout(orderRes) {
        const loaded = await loadPaymentScript('https://sdk.cashfree.com/js/v3/cashfree.js');
        if (!loaded || typeof window.Cashfree === 'undefined') {
            Swal.fire('Error', 'Cashfree SDK failed to load', 'error');
            return;
        }

        const mode = orderRes.data?.mode || 'sandbox';
        appendLog('Initializing Cashfree SDK...', { mode, is_subscription: !!orderRes.data?.is_subscription });
        const cashfree = window.Cashfree({ mode });
        const result = orderRes.data?.is_subscription
            ? await cashfree.subscriptionsCheckout({
                subsSessionId: orderRes.data.subscription_session_id || orderRes.data.payment_session_id,
                redirectTarget: '_modal',
            })
            : await cashfree.checkout({
                paymentSessionId: orderRes.data.payment_session_id,
                redirectTarget: '_modal',
            });

        if (result?.error) {
            appendLog('Cashfree Checkout Closed/Error:', result.error);
            Swal.fire('Cancelled', result.error.message || 'Payment cancelled', 'info');
            return;
        }

        appendLog('Cashfree Checkout Closed/Completed:', result);
        await callWebhook({
            transaction_id: orderRes.data.order_id,
            method: orderRes.type,
        });
    }

    async function startPhonePeCheckout(orderRes) {
        if (orderRes.data?.subscription) {
            const rawQr = orderRes.data.qr_code;
            const qrValue = typeof rawQr === 'string' ? rawQr : (rawQr?.intent_url || '');
            if (!qrValue) {
                Swal.fire('Error', 'PhonePe QR code not generated', 'error');
                return;
            }
            await loadPaymentScript('https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js');
            const qrContainer = document.getElementById('phonepeQrContainer');
            qrContainer.innerHTML = '';
            if (typeof window.QRCode !== 'undefined' && !qrValue.startsWith('data:image')) {
                const holder = document.createElement('div');
                holder.style.display = 'inline-block';
                holder.style.padding = '12px';
                holder.style.background = '#ffffff';
                holder.style.borderRadius = '8px';
                qrContainer.appendChild(holder);
                new window.QRCode(holder, {
                    text: qrValue,
                    width: 260,
                    height: 260,
                    correctLevel: window.QRCode.CorrectLevel.L,
                });
            } else {
                const qrImg = qrValue.startsWith('data:image')
                    ? `<img src="${qrValue}" class="img-fluid" style="max-width:220px;">`
                    : `<img src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=${encodeURIComponent(qrValue)}" class="img-fluid">`;
                $('#phonepeQrContainer').html(qrImg);
            }
            $('#phonepeAmountBadge').text('₹' + (orderRes.data.amount ?? orderRes.amount ?? 0));
            const instructionText = rawQr?.instructions?.en || 'Scan this QR code with any UPI app to set up AutoPay mandate';
            $('#phonepeInstruction').text(instructionText);

            const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent || '') && !window.MSStream;
            const upiApps = isIOS ? (rawQr?.upi_apps?.ios || []) : (rawQr?.upi_apps?.android || []);
            const upiAppsHtml = upiApps.map(app =>
                `<a href="${app.intent_url}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">${app.name}</a>`
            ).join('');
            $('#phonepeUpiApps').html(upiAppsHtml);

            $('#phonepePollStatus').text('Waiting for payment confirmation...');
            $('#phonepeQrModal').modal('show');

            let expiryTimer = null;
            if (orderRes.data.qr_expires_at) {
                const expiryMs = new Date(orderRes.data.qr_expires_at).getTime();
                const updateTimer = () => {
                    const diff = Math.max(0, expiryMs - Date.now());
                    const totalSec = Math.floor(diff / 1000);
                    const min = Math.floor(totalSec / 60);
                    const sec = String(totalSec % 60).padStart(2, '0');
                    $('#phonepeTimer').text(`${min}:${sec}`);
                    if (diff <= 0) {
                        clearInterval(expiryTimer);
                        clearInterval(pollTimer);
                        $('#phonepePollStatus').text('Session expired. Please retry.');
                    }
                };
                updateTimer();
                expiryTimer = setInterval(updateTimer, 1000);
            }

            const orderId = orderRes.data.order_id || orderRes.data.transactionId || orderRes.crafty_id;
            let pollInFlight = false;
            let handledTerminal = false;

            const pollTimer = setInterval(() => {
                if (pollInFlight || handledTerminal) return;
                pollInFlight = true;

                $.ajax({
                    url: '/api/order_status',
                    method: 'POST',
                    global: false,
                    data: { order_id: orderId, type: orderRes.type },
                }).done((res) => {
                    if (handledTerminal) return;
                    const state = res?.status || res?.data?.status || res?.data?.state || res?.state;
                    const isActive = res?.is_active === true || res?.data?.is_active === true;
                    const isFailed = res?.is_failed === true || res?.data?.is_failed === true;
                    if (res?.msg) {
                        $('#phonepePollStatus').text(res.msg);
                    }
                    if (isActive || state === 'COMPLETED' || state === 'ACTIVE') {
                        handledTerminal = true;
                        clearInterval(pollTimer);
                        if (expiryTimer) clearInterval(expiryTimer);
                        $('#phonepeQrModal').modal('hide');
                        appendLog('PhonePe Order Status Active:', res);
                        callWebhook({ transaction_id: orderId, method: orderRes.type });
                    } else if (isFailed || state === 'FAILED' || state === 'EXPIRED' || state === 'DECLINED' || state === 'REJECTED') {
                        handledTerminal = true;
                        clearInterval(pollTimer);
                        if (expiryTimer) clearInterval(expiryTimer);
                        $('#phonepePollStatus').text(res?.msg || 'Payment failed.');
                    }
                }).always(() => {
                    pollInFlight = false;
                });
            }, 1000);

            $('#phonepeQrModal').one('hidden.bs.modal', () => {
                clearInterval(pollTimer);
                if (expiryTimer) clearInterval(expiryTimer);
            });
            return;
        }

        const loaded = await loadPaymentScript('https://mercury.phonepe.com/web/bundle/checkout.js');
        if (!loaded || typeof window.PhonePeCheckout === 'undefined') {
            Swal.fire('Error', 'PhonePe SDK failed to load', 'error');
            return;
        }

        window.PhonePeCheckout.transact({
            tokenUrl: orderRes.data.redirectUrl,
            type: 'IFRAME',
            callback: function (response) {
                appendLog('PhonePe Checkout Callback:', { response });
                if (response === 'CONCLUDED') {
                    callWebhook({
                        transaction_id: orderRes.data.transactionId,
                        method: orderRes.type,
                    });
                } else if (response === 'USER_CANCEL') {
                    Swal.fire('Cancelled', 'PhonePe checkout closed by user', 'info');
                }
            },
        });
    }

    $(function () {
        const urlParams = new URLSearchParams(window.location.search);
        const returnTxnId = urlParams.get('transaction_id');
        const returnType = urlParams.get('type');
        if (returnTxnId && returnType) {
            appendLog('Returned from gateway redirect:', { transaction_id: returnTxnId, type: returnType });
            callWebhook({
                transaction_id: returnTxnId,
                method: returnType,
            });
        }

        $('#clearLogBtn').on('click', () => {
            $('#checkoutLog').text('Ready.');
        });

        $('#paymentTypeSelect').on('change', function () {
            const type = $(this).val();
            $('#subPlanGroup').toggleClass('d-none', type !== 'subscription');
            $('#offerPackageGroup').toggleClass('d-none', type !== 'offer_sub');
            $('#templateGroup').toggleClass('d-none', type !== 'template');
        });

        $('#checkoutForm').on('submit', function (e) {
            e.preventDefault();

            const type = $('#paymentTypeSelect').val();
            let p = '';
            if (type === 'subscription') {
                p = $('#subPlanSelect').val();
            } else if (type === 'offer_sub') {
                p = $('#offerPackageSelect').val();
            } else if (type === 'template') {
                p = JSON.stringify([{ type: 0, id: $('#templateSelect').val() }]);
            }

            if (!p) {
                Swal.fire('Error', 'Please select a valid item', 'error');
                return;
            }

            const payload = {
                p: p,
                name: $('#custName').val(),
                email: $('#custEmail').val(),
                number: $('#custNumber').val(),
                code: $('#promoCode').val() || undefined,
                seats: parseInt($('#seatsCount').val() || '1', 10),
                url: window.location.href,
            };

            appendLog('Calling /api/payment/order/create...', payload);
            if (window.showLoader) window.showLoader();

            $.ajax({
                url: '/api/payment/order/create',
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify(payload),
            }).done(async (res) => {
                if (window.hideLoader) window.hideLoader();
                appendLog('Order Create Response:', res);

                if (!res.success) {
                    Swal.fire('Order Failed', res.msg || 'Unable to create order', 'error');
                    return;
                }

                const orderRes = res;
                const gatewayType = orderRes.type;

                if (gatewayType === 'razorpay') {
                    await startRazorpayCheckout(orderRes);
                } else if (gatewayType === 'cashfree') {
                    await startCashfreeCheckout(orderRes);
                } else if (gatewayType === 'phonepe_pg') {
                    await startPhonePeCheckout(orderRes);
                } else {
                    Swal.fire('Info', `Gateway "${gatewayType}" initialized. Check Flow Log for response.`, 'info');
                }
            }).fail((xhr) => {
                if (window.hideLoader) window.hideLoader();
                appendLog('Order Create Error:', xhr.responseJSON || xhr.statusText);
                Swal.fire('Error', xhr.responseJSON?.msg || xhr.responseJSON?.message || 'Order creation failed', 'error');
            });
        });
    });
</script>
</body>
</html>

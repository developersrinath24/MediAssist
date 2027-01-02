<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Test payment | MediAssist</title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/css/schedule.css'), 'attr') ?>">
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
</head>
<body>
<header><nav><a class="brand" href="<?= esc(site_url('patient/appointments'), 'attr') ?>">← My appointments</a></nav></header>
<main>
    <h1>Consultation payment</h1>
    <section>
        <h2>INR <?= number_format($amount / 100, 2) ?></h2>
        <p>Razorpay test mode · Use test cards only.</p>
        <form id="receipt" method="post" action="<?= esc(site_url('patient/appointments/' . $reference . '/verify'), 'attr') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="razorpay_payment_id">
            <input type="hidden" name="razorpay_order_id">
            <input type="hidden" name="razorpay_signature">
            <button type="button" disabled>Pay with Razorpay</button>
            <p id="message" role="status">Loading checkout…</p>
        </form>
    </section>
</main>
<script>
const form = document.getElementById('receipt');
const button = form.querySelector('button');
const message = document.getElementById('message');
const end = performance.now() + (<?= (int) $expires_at - time() ?> * 1000);
let checkout;
let submitted = false;
function expired() {
    if (performance.now() < end || submitted) return false;
    button.disabled = true;
    message.textContent = 'Hold expired. Check your appointments before making another booking.';
    if (checkout) checkout.close();
    checkout = null;
    return true;
}
if (!window.Razorpay) {
    message.textContent = 'Razorpay could not load. Check your connection.';
} else if (!expired()) {
    message.textContent = 'Complete payment before your hold expires.';
    button.disabled = false;
    setInterval(expired, 1000);
    button.addEventListener('click', () => {
        if (expired() || submitted) return;
        button.disabled = true;
        checkout = new Razorpay({
            key: <?= json_encode($key_id, JSON_HEX_TAG) ?>,
            order_id: <?= json_encode($order_id, JSON_HEX_TAG) ?>,
            amount: <?= (int) $amount ?>,
            currency: 'INR',
            name: 'MediAssist',
            timeout: Math.max(1, Math.floor((end - performance.now()) / 1000)),
            handler(response) {
                submitted = true;
                for (const field of ['razorpay_payment_id', 'razorpay_order_id', 'razorpay_signature']) {
                    form.elements[field].value = response[field];
                }
                form.submit();
            },
            modal: {ondismiss() {
                checkout = null;
                if (!submitted && !expired()) button.disabled = false;
            }}
        });
        checkout.open();
    });
}
</script>
</body>
</html>

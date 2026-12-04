# Website release acceptance gate

Status: NOT VERIFIED. Record commit, staging URL, browser/device, test date and evidence for every item. Use fictional accounts, synthetic clinical data and sandbox payments. Never run destructive or financial scenarios against production.

- [ ] Public homepage, Patient, Plus, Workforce, Trains and all four directories: mobile/desktop, empty data, filters, pagination, disabled location, keyboard focus, screen-reader labels.
- [ ] Guest login, registration, OTP, password recovery, country code and profile; role-based doctor/provider access; inactive accounts rejected.
- [ ] Appointment acceptance/cancellation/completion, foreign-account denial, CSRF rejection, rejected GET mutations, concurrent completion, verified payment unchanged, no duplicate settlement, notification failure.
- [ ] Shopping cart add/remove, free and paid bookings, sandbox Paystack, transfer and wallet; no forged payments; order and refund reconciliation.
- [ ] Recruitment notice approval and version alignment, registration eligibility, credential review, separate employer and professional account tests.
- [ ] Authorized private medical files and cross-account denial; historical public URL revocation verified separately.
- [ ] SEO canonical origin, sitemap, noindex private pages, asset failures, mobile Lighthouse and measured server/database timings.
- [ ] Web cache actions POST with CSRF and active super-admin only. Administrative clients must use POST; GET links must not be restored.
- [ ] Review all remaining state-changing GET/ANY routes, legacy OTP and installer behavior, appointment deletion/retention policy, session revocation and all unknown callers before release.
- [ ] Document deployed commit and rollback procedure; no unresolved critical/high findings before public release.

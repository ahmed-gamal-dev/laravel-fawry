# Changelog

## Unreleased

- Add explicit direct saved-card and 3DS flows using the documented token/CVV signature fields.
- Return typed authentication actions without inventing a final payment status.
- Verify Notification V2 against the original signed status and payment-method text, including uppercase `PAYATFAWRY`.

## 1.0.0 - 2026-12-12

- Initial release of the Laravel FawryPay server API client.

# Contributing

1. Open an issue before starting a large change.
2. Run `composer install` and `composer test`.
3. Add a test for every behaviour you change.
4. Never commit real credentials, phone numbers or callback data.

Changes to how a payment settles need extra care: when the evidence conflicts, a payment must go to `needs_review`, never `succeeded`.

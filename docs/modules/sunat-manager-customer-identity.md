# Customer fiscal identity for SUNAT Manager

The authenticated company route `GET /api/v1/customers/{customer}` returns
nullable `dni`, `ruc` and `fiscal_document_type` in its `data` object.
Supply the active `company` header and use the existing customer view policy.
DNI and RUC are strings of 8 and 11 digits respectively. The selection is
`dni`, `ruc` or null. A selected value requires its corresponding number.
The legacy `tax_id` remains independent, including for existing customers.

Use the actual customer ID from the authorized company. Never accept a client
supplied company ID as a substitute for active company authorization. This
identity is current customer data, not a fiscal document snapshot. Copy the
selected type, number and relevant name into the fiscal document at issuance
and read that snapshot in historical records. Do not infer a type from
`tax_id` or fill missing customer data with sandbox identifiers. Use isolated
fixtures, and link sandbox boletas to the fixture customer's ID.

## Company activation

SUNAT Manager owns the switch, its storage and its scheduled work. Scope the
setting to the active company. Check both active-company membership and the
company's `owner_id` on writes. A missing setting means disabled. Recheck
activation immediately before communicating with SUNAT or SIRE, including
for work already in the queue. Internal invoice and payment entry points
continue normally, and disabling the module preserves its history.

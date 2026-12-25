## CodeCave_EAN

Module that adds an EAN payment method on checkout.

### Installation
```
composer require codecave/magento2-ean
```

### Services

Other modules read and change EAN data through these interfaces in `CodeCave\EAN\Api`:

| Interface | What it does |
|---|---|
| `EanNumberInterface` | Cleans a number (white space and dashes) and checks for exactly 13 digits. Checkout uses the same code. |
| `EanOrderReadInterface` | Reads one order's EAN details, searches EAN orders, and totals them by number, institution, store view or month. |
| `EanOrderManagementInterface` | Corrects the EAN details of an order and adds an internal order comment with the admin and the changed fields. |
| `SettingsReadInterface` | Reads the payment method's settings at a scope, with where each value comes from, and whether a store view offers EAN to a country. |
| `SettingsManagementInterface` | Changes those settings, all or none. |

Both writing services have a `preview()` that saves nothing. They take the id of an active admin user, and optionally
the `revision` that was read before: when the data has changed since, they refuse. A refusal is a
`CodeCave\EAN\Exception\RefusalException`, and then nothing was written.

An order that is canceled, closed or paid with another method cannot be corrected. On an invoiced order the correction
shows on later prints; an invoice that was already sent keeps the old details.

Times are UTC. Totals are in the base currency per website, and leave canceled orders out unless their status is asked for.

### Tests

- Unit: `vendor/bin/phpunit --bootstrap vendor/autoload.php <module>/Test/Unit`, after `bin/magento setup:di:compile`.
- Integration: Magento's integration test framework on `Test/Integration`.

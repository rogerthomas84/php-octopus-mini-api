Usage guide
===========

This guide covers everything the library can do: authenticating, reading your account, finding your current
electricity tariff, fetching standing charges and unit rates, retrieving consumption, and reading live usage from an
Octopus Home Mini.

> **Gas is not supported.** The library only implements the electricity side of the Octopus API. Gas meter points
> on your account are returned as the raw arrays from the API (see [Gas](#gas)).

Contents
--------

1. [Requirements and installation](#1-requirements-and-installation)
2. [Configuration and authentication](#2-configuration-and-authentication)
3. [Your account, properties and meters](#3-your-account-properties-and-meters)
4. [Finding your current tariff](#4-finding-your-current-tariff)
5. [Standing charges and unit rates](#5-standing-charges-and-unit-rates)
6. [Electricity consumption](#6-electricity-consumption)
7. [Live consumption from a Home Mini](#7-live-consumption-from-a-home-mini)
8. [Gas](#gas)
9. [Error handling](#9-error-handling)
10. [Complete example](#10-complete-example)
11. [Method reference](#11-method-reference)

---

1. Requirements and installation
--------------------------------

* PHP 8.4 or later, with the `json` extension
* An Octopus Energy account and its API key
* For live consumption: an [Octopus Home Mini](https://octopus.typeform.com/to/B5ifg5rQ)

```bash
composer require rogerthomas84/php-octopus-mini-api
```

---

2. Configuration and authentication
-----------------------------------

### What you need

| Setting | Example | Where to find it | Needed for |
|---|---|---|---|
| API key | `sk_live_...` | [Octopus dashboard → Personal details → API access](https://octopus.energy/dashboard/new/accounts/personal-details/api-access) | Account details, consumption, GraphQL (if no email/password) |
| Account number | `A-AAAA1111` | Your bill, or the same API access page | Account details, GraphQL |
| MPAN | `1000000000000` | The API access page, or [from your account](#finding-your-mpan-and-serial-number) | Consumption |
| Meter serial number | `21E0000000` | The API access page, or [from your account](#finding-your-mpan-and-serial-number) | Consumption |
| Email and password | | Your Octopus login | GraphQL (optional, the API key works too) |

Tariff prices (standing charges and unit rates) are public, so they need no credentials at all.

Keep credentials out of your code. The examples here read them from environment variables:

```bash
export OCTOPUS_API_KEY="sk_live_..."
export OCTOPUS_ACCOUNT_NUMBER="A-AAAA1111"
export OCTOPUS_MPAN="1000000000000"
export OCTOPUS_SERIAL_NUMBER="21E0000000"
# Optional
export OCTOPUS_EMAIL="you@example.com"
export OCTOPUS_PASSWORD="..."
```

### Configuring the library

Everything starts from the shared `OctopusApiSingleton` instance. Every setter returns the instance, so calls can be
chained:

```php
use Rt\OctopusAPI\OctopusApiSingleton;

$api = OctopusApiSingleton::getInstance()
    ->setApiKey(getenv('OCTOPUS_API_KEY'))
    ->setAccountNumber(getenv('OCTOPUS_ACCOUNT_NUMBER'))
    ->setMpan(getenv('OCTOPUS_MPAN'))
    ->setSerialNumber(getenv('OCTOPUS_SERIAL_NUMBER'));
```

You only need to set what you use. Reading a setting that hasn't been set (e.g. calling `getMpan()`, or a method
that needs the MPAN) throws an `OctopusApiException` with a message naming the missing setting.

### How authentication works

The library talks to two Octopus APIs, which authenticate differently.

**REST API** (account details, consumption, tariffs)

Requests that need authentication send your API key as the HTTP Basic auth username, with an empty password. This
happens automatically once `setApiKey()` has been called. Tariff endpoints are public, and the library sends no
credentials to them.

**GraphQL API** (live consumption, meter device ID)

GraphQL needs a short-lived token (valid for 60 minutes), obtained with the `obtainKrakenToken` mutation. The
library gets a token the first time one is needed, caches it, and gets a new one automatically shortly before it
expires. You can authenticate in either of two ways:

```php
// Option 1: email and password
$api->setEmail(getenv('OCTOPUS_EMAIL'))
    ->setPassword(getenv('OCTOPUS_PASSWORD'));

// Option 2: API key only. If no email/password is set, the API key is used.
$api->setApiKey(getenv('OCTOPUS_API_KEY'));

$graphQl = $api->getOctopusGraphQL();
$token = $graphQl->getToken(); // optional: getting a token is automatic
```

If both are set, the email and password are used. Creating the GraphQL client makes no network requests; the first
request happens when you call a method that needs data.

You can also use the GraphQL client directly, without the singleton, for example to reuse a token you already
have:

```php
use Rt\OctopusAPI\OctopusGraphQL;

// email, password, account number, [existing token], [Guzzle client], [API key]
$graphQl = new OctopusGraphQL(null, null, 'A-AAAA1111', $existingToken);
$graphQl = new OctopusGraphQL(null, null, 'A-AAAA1111', null, null, getenv('OCTOPUS_API_KEY'));
```

You can also run your own GraphQL queries. `query()` returns the `data` part of the response, and throws an
`OctopusApiException` if the response contains errors:

```php
$data = $graphQl->query(
    'query($accountNumber: String!) { account(accountNumber: $accountNumber) { balance } }',
    ['accountNumber' => 'A-AAAA1111']
);
echo $data['account']['balance'];
```

### Using your own HTTP client

By default the library creates a Guzzle client with a 30 second timeout. To change that (timeouts, a proxy, retry
middleware, logging), pass your own:

```php
$api->setHttpClient(new \GuzzleHttp\Client([
    'timeout' => 10,
    'proxy' => 'http://proxy.internal:3128',
]));
```

### Resetting the instance

Changing the email, password, account number, API key or HTTP client throws away the cached GraphQL client (and its
token), so the new values are used straight away. To discard everything, for example between tests:

```php
OctopusApiSingleton::resetInstance();
```

---

3. Your account, properties and meters
--------------------------------------

`getAccount()` returns your account, with every property you've been supplied at, and its meter points, meters and
agreements (tariffs). It needs the account number and API key.

```php
$account = $api->getAccount();

echo $account->getNumber() . "\n";

foreach ($account->getProperties() as $property) {
    echo $property->getAddressLine1() . ', ' . $property->getTown() . ' ' . $property->getPostcode() . "\n";
    echo 'Moved in: ' . $property->getMovedInAt()?->format('Y-m-d') . "\n";
    echo 'Moved out: ' . ($property->getMovedOutAt()?->format('Y-m-d') ?? 'still here') . "\n";

    foreach ($property->getElectricityMeterPoints() as $meterPoint) {
        echo '  MPAN ' . $meterPoint->getMpan()
            . ($meterPoint->isExport() ? ' (export)' : ' (import)') . "\n";
        echo '  Profile class: ' . ($meterPoint->getProfileClass() ?? 'n/a') . "\n";
        echo '  Estimated annual consumption: ' . ($meterPoint->getConsumptionStandard() ?? 'n/a') . " kWh\n";

        foreach ($meterPoint->getMeters() as $meter) {
            echo '    Meter ' . $meter->getSerialNumber() . "\n";
            foreach ($meter->getRegisters() as $register) {
                echo '      Register ' . $register->getIdentifier() . ': ' . $register->getRate()
                    . ($register->getIsSettlementRegister() ? ' (settlement)' : '') . "\n";
            }
        }

        foreach ($meterPoint->getAgreements() as $agreement) {
            echo '    ' . $agreement->getTariffCode()
                . ' from ' . $agreement->getValidFrom()?->format('Y-m-d')
                . ' to ' . ($agreement->getValidTo()?->format('Y-m-d') ?? 'open-ended') . "\n";
        }
    }
}
```

What the objects contain:

| Class | Methods |
|---|---|
| `AccountDto` | `getNumber()`, `getProperties()` |
| `PropertyDto` | `getId()`, `getMovedInAt()`, `getMovedOutAt()`, `getAddressLine1/2/3()`, `getTown()`, `getCounty()`, `getPostcode()`, `getElectricityMeterPoints()`, `getGasMeterPoints()` |
| `ElectricityMeterPointDto` | `getMpan()`, `getProfileClass()`, `getConsumptionStandard()`, `isExport()`, `getMeters()`, `getAgreements()`, `getCurrentAgreement()` |
| `MeterDto` | `getSerialNumber()`, `getRegisters()` |
| `MeterRegisterDto` | `getIdentifier()`, `getRate()`, `getIsSettlementRegister()` |
| `AgreementDto` | `getTariffCode()`, `getValidFrom()`, `getValidTo()`, `isValidForDateTime()`, `getProductCode()`, `getRegionCode()`, `getParsedTariffCode()`, `isSingleRegister()`, `isDualRegister()`, `isEconomySeven()` |

Lists are always arrays, possibly empty. Missing address lines come back as empty strings. Export meter points
usually have no profile class or consumption standard, so those return `null`.

### Finding your MPAN and serial number

If you don't know your MPAN and meter serial number, read them from the account. You only need the API key and
account number for this:

```php
$account = $api->getAccount();
foreach ($account->getProperties() as $property) {
    foreach ($property->getElectricityMeterPoints() as $meterPoint) {
        if ($meterPoint->isExport()) {
            continue;
        }
        foreach ($meterPoint->getMeters() as $meter) {
            $api->setMpan($meterPoint->getMpan())
                ->setSerialNumber($meter->getSerialNumber());
            break 3;
        }
    }
}
```

If a meter point lists more than one meter (e.g. after a meter exchange), try each serial number with
`getHalfHourReadings()`. Only the meter currently fitted returns recent data.

---

4. Finding your current tariff
------------------------------

Each meter point has a list of **agreements**. An agreement is a tariff code with the dates it applied. Your current
tariff is the agreement whose period includes now:

```php
$meterPoint = $account->getProperties()[0]->getElectricityMeterPoints()[0];

$agreement = $meterPoint->getCurrentAgreement();           // now
$agreement = $meterPoint->getCurrentAgreement(new DateTime('2024-06-01')); // at a past date

if ($agreement === null) {
    echo "No tariff in force at that time\n";
} else {
    echo $agreement->getTariffCode() . "\n";  // E-1R-VAR-22-11-01-K
    echo $agreement->getProductCode() . "\n"; // VAR-22-11-01
    echo $agreement->getRegionCode() . "\n";  // K
}
```

To get the current tariff for every electricity meter point on the account, import and export:

```php
foreach ($account->getProperties() as $property) {
    foreach ($property->getElectricityMeterPoints() as $meterPoint) {
        $agreement = $meterPoint->getCurrentAgreement();
        printf(
            "%s %s: %s\n",
            $meterPoint->isExport() ? 'Export' : 'Import',
            $meterPoint->getMpan(),
            $agreement?->getTariffCode() ?? 'no current tariff'
        );
    }
}
```

### Tariff codes

A tariff code has four parts, `{fuel}-{registers}-{product code}-{region}`:

| Part | Values | Example (`E-1R-AGILE-24-10-01-C`) |
|---|---|---|
| Fuel | `E` electricity, `G` gas | `E` |
| Registers | `1R` single rate, `2R` dual rate (e.g. Economy 7) | `1R` |
| Product code | The product the tariff belongs to | `AGILE-24-10-01` |
| Region | GSP group letter: A–H, J–N, P | `C` (London) |

`TariffCode` parses a code for you:

```php
use Rt\OctopusAPI\Util\TariffCode;

$tariff = TariffCode::parse('E-2R-VAR-22-11-01-K');  // InvalidArgumentException if malformed
$tariff->getFuel();          // "E"
$tariff->getRegisters();     // "2R"
$tariff->getProductCode();   // "VAR-22-11-01"
$tariff->getRegionCode();    // "K"
$tariff->isElectricity();    // true
$tariff->isDualRegister();   // true

// or from an agreement:
$agreement->getParsedTariffCode();
```

The dual rate check matters because single and dual rate tariffs have different unit rate endpoints (see below):

```php
$agreement->isSingleRegister(); // E-1R-...
$agreement->isDualRegister();   // E-2R-... (same as isEconomySeven())
```

### Agreement dates

Agreement periods (and rate periods, below) work the same way as the Octopus API:

* `valid_from` is **inclusive** and `valid_to` is **exclusive**, so when one tariff ends at midnight and the next
  begins at midnight, only the new one applies at midnight.
* A `null` `valid_to` means the period has no end (it's still in force). A `null` `valid_from` means it has no start.

`isValidForDateTime()` follows these rules and compares instants, so it works with dates in any timezone.

---

5. Standing charges and unit rates
----------------------------------

All prices are in **pence**. Standing charges are pence per day; unit rates are pence per kWh. Tariff prices are
public, so these methods need no credentials.

### VAT

Every price comes from the API with two values:

| Method | Meaning |
|---|---|
| `getValueIncVat()` | The price including VAT: **what you actually pay** |
| `getValueExcVat()` | The price excluding VAT |

Octopus calculates the VAT-inclusive figure itself, so use `getValueIncVat()` for anything you're billed. There's
no need to add VAT yourself. Some tariffs report the same value for both (for example, where no VAT applies to that
price), so don't assume `getValueIncVat()` is always higher.

```php
$pence = $charge->getValueIncVat();       // e.g. 54.4444
$pounds = $pence / 100;                   // £0.544444
printf("£%.2f per day\n", $pounds);       // £0.54 per day
```

### Payment method

Some tariffs (variable/Flexible ones in particular) publish two prices for each period: one for customers paying by
direct debit (`DIRECT_DEBIT`), and a slightly higher one for everyone else (`NON_DIRECT_DEBIT`). Others publish one
price for everyone (`null` payment method).

```php
$charge->getPaymentMethod();   // "DIRECT_DEBIT", "NON_DIRECT_DEBIT" or null
$charge->isDirectDebit();      // true / false
$charge->isNonDirectDebit();   // true / false
```

The `getCurrent...()` methods below handle this for you. They return the price for your payment method (direct
debit by default), or the price that applies to everyone if the tariff has only one.

### Current standing charge and unit rate

The simplest way to get what you're paying right now:

```php
use Rt\OctopusAPI\Services\ElectricityService;

$electricity = $api->getElectricityService();
$tariffCode = $meterPoint->getCurrentAgreement()->getTariffCode();

$standingCharge = $electricity->getCurrentStandingCharge($tariffCode);
printf("Standing charge: %.2fp/day inc. VAT (%.2fp exc. VAT)\n",
    $standingCharge->getValueIncVat(),
    $standingCharge->getValueExcVat()
);

$unitRate = $electricity->getCurrentStandardUnitRate($tariffCode);
printf("Unit rate: %.2fp/kWh inc. VAT\n", $unitRate->getValueIncVat());
```

Each `getCurrent...()` method takes optional arguments for the payment method and the time:

```php
// If you don't pay by direct debit
$electricity->getCurrentStandingCharge($tariffCode, ElectricityService::PAYMENT_METHOD_NON_DIRECT_DEBIT);

// The price at another time
$electricity->getCurrentStandardUnitRate($tariffCode, at: new DateTime('2024-06-01 18:00'));
```

They return `null` if no price applies at that time (e.g. before the tariff existed).

**Half-hourly tariffs (Agile etc.)**: the price changes every 30 minutes, and `getCurrentStandardUnitRate()` returns
the price for the half hour containing the given time.

**Dual rate tariffs (Economy 7, `E-2R-...`)** have separate day and night unit rates and no standard rate. Use the
day/night methods instead. Calling `getStandardUnitRates()` or `getCurrentStandardUnitRate()` with a dual rate tariff
(or the day/night methods with a single rate tariff) throws an `InvalidArgumentException`.

```php
if ($agreement->isDualRegister()) {
    $day = $electricity->getCurrentDayUnitRate($tariffCode);
    $night = $electricity->getCurrentNightUnitRate($tariffCode);
    printf("Day: %.2fp/kWh, Night: %.2fp/kWh\n", $day->getValueIncVat(), $night->getValueIncVat());
} else {
    $rate = $electricity->getCurrentStandardUnitRate($tariffCode);
    printf("Unit rate: %.2fp/kWh\n", $rate->getValueIncVat());
}
```

The API doesn't say when the night rate starts and ends. That depends on your meter (often 7 hours between
midnight and 8am, in GMT), so check your meter or bill.

### Prices over a period of time

To get every price that applied in a date range (for price history, or to cost consumption):

```php
$from = new DateTime('2024-01-01T00:00:00Z');
$to = new DateTime('2024-02-01T00:00:00Z');

$standingCharges = $electricity->getStandingCharges($tariffCode, $from, $to);
$unitRates = $electricity->getStandardUnitRates($tariffCode, $from, $to);
$dayRates = $electricity->getDayUnitRates($e7TariffCode, $from, $to);     // dual rate only
$nightRates = $electricity->getNightUnitRates($e7TariffCode, $from, $to); // dual rate only

foreach ($unitRates as $rate) {
    printf("%s to %s: %.2fp/kWh (%s)\n",
        $rate->getValidFrom()?->format('Y-m-d H:i'),
        $rate->getValidTo()?->format('Y-m-d H:i') ?? 'now',
        $rate->getValueIncVat(),
        $rate->getPaymentMethod() ?? 'any payment method'
    );
}
```

Notes:

* Both dates are optional. Leave them out to get the tariff's whole price history.
* The API returns every price whose period overlaps the range, so the first and last may start before `$from` or
  end after `$to`.
* Results are newest first, as the API returns them.
* Prices are fetched in pages of up to 1,500 (the API's maximum), and every page is fetched automatically. A year of
  Agile prices (about 17,500) takes around 12 requests. The fourth argument sets the page size (1 to 1,500); it
  affects how many requests are made, not how many results you get.
* For a tariff with direct debit and non-direct debit prices, both are returned. Filter with `isDirectDebit()` or
  `isNonDirectDebit()`.
* Dates in any timezone are accepted; they're converted to UTC before being sent.

To find the price that applied at a particular time from a list:

```php
$at = new DateTime('2024-01-15 17:30', new DateTimeZone('Europe/London'));
foreach ($unitRates as $rate) {
    if ($rate->isValidForDateTime($at) && $rate->getPaymentMethod() !== 'NON_DIRECT_DEBIT') {
        echo $rate->getValueIncVat();
        break;
    }
}
```

### Prices for any tariff

The tariff code doesn't need to be on your account. You can look up any public electricity tariff, for example to
compare Agile prices in your region with what you pay now:

```php
$region = $agreement->getRegionCode();
$agileRate = $electricity->getCurrentStandardUnitRate("E-1R-AGILE-24-10-01-{$region}");
```

---

6. Electricity consumption
--------------------------

`getHalfHourReadings()` returns consumption for the configured MPAN and meter serial number. It needs the API key,
MPAN and serial number.

```php
$readings = $api->getElectricityService()->getHalfHourReadings(
    new DateTime('2024-01-01T00:00:00Z'), // from (inclusive)
    new DateTime('2024-01-08T00:00:00Z')  // to
);

foreach ($readings as $reading) {
    printf("%s - %s: %.3f kWh\n",
        $reading['interval_start'],
        $reading['interval_end'],
        $reading['consumption']
    );
}
```

Each reading is an array:

| Key | Example | Meaning |
|---|---|---|
| `consumption` | `0.123` | Energy used in the interval, in **kWh** |
| `interval_start` | `2024-01-01T00:00:00Z` | Start of the interval (ISO 8601) |
| `interval_end` | `2024-01-01T00:30:00Z` | End of the interval |

Turn the interval strings into dates with `new DateTime($reading['interval_start'])`.

### Options

```php
$readings = $electricity->getHalfHourReadings(
    $from,
    $to,
    25000,      // page size, 1 to 25,000. Every page is fetched regardless.
    'period',   // 'period' = oldest first, '-period' = newest first (default)
    'day'       // optional grouping: 'hour', 'day', 'week', 'month', 'quarter'. null = half-hourly (default)
);
```

Grouping adds up the half-hourly readings in the API, which is much quicker for long periods:

```php
use Rt\OctopusAPI\Services\ElectricityService;

// Daily totals for the last 30 days
$daily = $electricity->getHalfHourReadings(
    new DateTime('-30 days'),
    new DateTime(),
    100,
    ElectricityService::ORDER_BY_PERIOD,
    'day'
);

// Monthly totals for a year
$monthly = $electricity->getHalfHourReadings(
    new DateTime('2024-01-01T00:00:00Z'),
    new DateTime('2025-01-01T00:00:00Z'),
    100,
    'period',
    'month'
);
$total = array_sum(array_column($monthly, 'consumption'));
printf("Total for 2024: %.1f kWh\n", $total);
```

Notes:

* Smart meter data usually arrives a day or two later, so the most recent readings may be missing. For data from the last few
  seconds, use the [Home Mini](#7-live-consumption-from-a-home-mini).
* Intervals with no data are left out rather than returned as zero.
* With grouping, the API doesn't always return results in date order, whatever `orderBy` says. Sort them yourself
  if order matters: `usort($daily, fn($a, $b) => strcmp($a['interval_start'], $b['interval_start']));`
* An invalid `orderBy` or `groupBy` throws an `InvalidArgumentException` before any request is made.

### Export (e.g. solar)

Export is recorded against a separate export MPAN on the same meter. To read it, set the export MPAN (and the
meter's serial number) before calling `getHalfHourReadings()`. The values are kWh exported.

```php
foreach ($property->getElectricityMeterPoints() as $meterPoint) {
    if ($meterPoint->isExport()) {
        $api->setMpan($meterPoint->getMpan())
            ->setSerialNumber($meterPoint->getMeters()[0]->getSerialNumber());
        $exported = $api->getElectricityService()->getHalfHourReadings($from, $to, 100, 'period', 'day');
    }
}
```

The export tariff (e.g. Outgoing) is that meter point's current agreement, and its unit rates are what you're paid
per kWh.

### Working out the cost of your consumption

Combining consumption with the unit rates and standing charges gives the cost of a period. This works for fixed,
variable and half-hourly tariffs:

```php
$from = new DateTime('2024-01-01T00:00:00Z');
$to = new DateTime('2024-01-08T00:00:00Z');
$tariffCode = $meterPoint->getCurrentAgreement($from)->getTariffCode();
$electricity = $api->getElectricityService();

$readings = $electricity->getHalfHourReadings($from, $to, 25000, 'period');
$unitRates = array_filter(
    $electricity->getStandardUnitRates($tariffCode, $from, $to),
    fn($rate) => !$rate->isNonDirectDebit()
);
$standingCharges = array_filter(
    $electricity->getStandingCharges($tariffCode, $from, $to),
    fn($charge) => !$charge->isNonDirectDebit()
);

$energyCost = 0.0; // pence
foreach ($readings as $reading) {
    $start = new DateTime($reading['interval_start']);
    foreach ($unitRates as $rate) {
        if ($rate->isValidForDateTime($start)) {
            $energyCost += $reading['consumption'] * $rate->getValueIncVat();
            break;
        }
    }
}

$standingCost = 0.0; // pence
for ($day = clone $from; $day < $to; $day->modify('+1 day')) {
    foreach ($standingCharges as $charge) {
        if ($charge->isValidForDateTime($day)) {
            $standingCost += $charge->getValueIncVat();
            break;
        }
    }
}

printf("Energy: £%.2f, standing charges: £%.2f, total: £%.2f (inc. VAT)\n",
    $energyCost / 100,
    $standingCost / 100,
    ($energyCost + $standingCost) / 100
);
```

This is an estimate. It assumes one tariff for the whole period (use `getCurrentAgreement($date)` for periods that
span a tariff change) and leaves out any discounts or credits on your bill.

---

7. Live consumption from a Home Mini
------------------------------------

With an Octopus Home Mini, the GraphQL API reports your electricity demand every few seconds. This needs the account
number, plus an email and password or an API key (see [authentication](#how-authentication-works)).

```php
$graphQl = $api->getOctopusGraphQL();

$watts = $graphQl->getLiveConsumption();
echo "Using {$watts}W right now\n";
```

The value is the current demand in **watts**. It can be zero, or negative while you're exporting more than you're
using (e.g. with solar).

For the full reading:

```php
$telemetry = $graphQl->getLiveTelemetry();

$telemetry->getReadAt();           // DateTime of the reading
$telemetry->getDemand();           // current demand, W
$telemetry->getConsumption();      // cumulative import meter reading, Wh
$telemetry->getConsumptionDelta(); // Wh since the previous reading (may be null)
$telemetry->getExport();           // cumulative export meter reading, Wh
```

Any value the Home Mini didn't report is `null`.

### The meter device ID

Live data is fetched for a smart meter device ID, which the library looks up from your account the first time and
then caches. To skip the lookup on later runs, save the ID and pass it in:

```php
$deviceId = $graphQl->getMeterDeviceId();   // e.g. "00-11-22-33-44-55-66-77"

// later, e.g. in a polling loop
$watts = $graphQl->getLiveConsumption($deviceId);
$telemetry = $graphQl->getLiveTelemetry($deviceId);
```

If the account has no smart meter device, `getMeterDeviceId()` throws an `OctopusApiException`.

### Polling

The Home Mini reports roughly every 10 seconds, so polling more often than that just returns the same reading.
Reuse the same `OctopusGraphQL` instance so the token and device ID stay cached:

```php
$graphQl = $api->getOctopusGraphQL();
$deviceId = $graphQl->getMeterDeviceId();

while (true) {
    $telemetry = $graphQl->getLiveTelemetry($deviceId);
    printf("[%s] %dW\n", $telemetry->getReadAt()?->format('H:i:s'), $telemetry->getDemand());
    sleep(10);
}
```

---

Gas
---

Gas isn't supported. There are no methods for gas tariffs, rates or consumption.

`PropertyDto::getGasMeterPoints()` returns your gas meter points exactly as the API sent them, as plain arrays
(an empty array if you don't have gas with Octopus):

```php
foreach ($property->getGasMeterPoints() as $gasMeterPoint) {
    echo $gasMeterPoint['mprn'] . "\n";
}
```

Gas tariff codes (`G-1R-...`) can be parsed with `TariffCode::parse()`, but passing one to the electricity service
throws an `InvalidArgumentException`.

---

9. Error handling
-----------------

The library throws three kinds of exception:

| Exception | When |
|---|---|
| `Rt\OctopusAPI\Exception\OctopusApiException` | A required setting is missing; a GraphQL error (e.g. wrong email/password); a response that isn't valid JSON or isn't in the expected format; no smart meter device or telemetry found |
| `InvalidArgumentException` | Invalid input, caught before any request: a malformed tariff code, a gas tariff code, a single/dual rate mismatch, an invalid `orderBy`/`groupBy` |
| `GuzzleHttp\Exception\GuzzleException` | HTTP problems: 4xx/5xx responses (e.g. `ClientException` for a 401 bad API key or a 404 unknown tariff), timeouts, connection failures |

```php
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use Rt\OctopusAPI\Exception\OctopusApiException;

try {
    $account = $api->getAccount();
} catch (ClientException $e) {
    // e.g. 401 (bad API key) or 404 (unknown account)
    echo 'Octopus returned HTTP ' . $e->getResponse()->getStatusCode() . "\n";
} catch (GuzzleException $e) {
    echo 'Could not reach Octopus: ' . $e->getMessage() . "\n";
} catch (OctopusApiException $e) {
    echo 'Problem: ' . $e->getMessage() . "\n";
}
```

GraphQL error messages include the Octopus error code, which helps when searching or contacting support, e.g.
`Octopus GraphQL error: Invalid data. Please make sure the credentials are correct. (KT-CT-1138)`.

---

10. Complete example
--------------------

A script that prints the current tariff and prices for every electricity meter point, yesterday's usage, and the
live demand:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Exception\GuzzleException;
use Rt\OctopusAPI\Exception\OctopusApiException;
use Rt\OctopusAPI\OctopusApiSingleton;

$api = OctopusApiSingleton::getInstance()
    ->setApiKey(getenv('OCTOPUS_API_KEY'))
    ->setAccountNumber(getenv('OCTOPUS_ACCOUNT_NUMBER'));

try {
    $account = $api->getAccount();
    $electricity = $api->getElectricityService();

    foreach ($account->getProperties() as $property) {
        if ($property->getMovedOutAt() !== null) {
            continue; // a previous address
        }
        echo $property->getAddressLine1() . ', ' . $property->getPostcode() . "\n";

        foreach ($property->getElectricityMeterPoints() as $meterPoint) {
            $agreement = $meterPoint->getCurrentAgreement();
            if ($agreement === null) {
                continue;
            }
            $tariffCode = $agreement->getTariffCode();

            printf("\n%s MPAN %s\n", $meterPoint->isExport() ? 'Export' : 'Import', $meterPoint->getMpan());
            printf("  Tariff:          %s (region %s)\n", $tariffCode, $agreement->getRegionCode());
            printf("  Since:           %s\n", $agreement->getValidFrom()?->format('j M Y'));
            printf("  Until:           %s\n", $agreement->getValidTo()?->format('j M Y') ?? 'no end date');

            $standingCharge = $electricity->getCurrentStandingCharge($tariffCode);
            if ($standingCharge !== null) {
                printf("  Standing charge: %.2fp/day inc. VAT\n", $standingCharge->getValueIncVat());
            }

            if ($agreement->isDualRegister()) {
                $day = $electricity->getCurrentDayUnitRate($tariffCode);
                $night = $electricity->getCurrentNightUnitRate($tariffCode);
                printf("  Day rate:        %.2fp/kWh inc. VAT\n", $day?->getValueIncVat());
                printf("  Night rate:      %.2fp/kWh inc. VAT\n", $night?->getValueIncVat());
            } else {
                $rate = $electricity->getCurrentStandardUnitRate($tariffCode);
                printf("  Unit rate:       %.2fp/kWh inc. VAT\n", $rate?->getValueIncVat());
            }

            // Yesterday's total, for the meter currently fitted
            $meter = $meterPoint->getMeters()[count($meterPoint->getMeters()) - 1] ?? null;
            if ($meter !== null) {
                $api->setMpan($meterPoint->getMpan())->setSerialNumber($meter->getSerialNumber());
                $yesterday = $api->getElectricityService()->getHalfHourReadings(
                    new DateTime('yesterday 00:00', new DateTimeZone('Europe/London')),
                    new DateTime('today 00:00', new DateTimeZone('Europe/London')),
                    100,
                    'period',
                    'day'
                );
                if (empty($yesterday)) {
                    echo "  Yesterday:       not available yet\n";
                } else {
                    $kwh = array_sum(array_column($yesterday, 'consumption'));
                    printf("  Yesterday:       %.2f kWh %s\n", $kwh, $meterPoint->isExport() ? 'exported' : 'used');
                }
            }
        }
    }

    // Live demand, if you have a Home Mini
    try {
        printf("\nLive demand: %dW\n", $api->getOctopusGraphQL()->getLiveConsumption());
    } catch (OctopusApiException $e) {
        echo "\nNo live data: " . $e->getMessage() . "\n";
    }
} catch (GuzzleException | OctopusApiException $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
```

---

11. Method reference
--------------------

### `OctopusApiSingleton`

| Method | Returns | Notes |
|---|---|---|
| `getInstance()` (static) | `OctopusApiSingleton` | The shared instance |
| `resetInstance()` (static) | `void` | Discards the shared instance and anything it cached |
| `setApiKey()`, `setAccountNumber()`, `setMpan()`, `setSerialNumber()`, `setEmail()`, `setPassword()` | `self` | Chainable |
| `getApiKey()`, `getAccountNumber()`, `getMpan()`, `getSerialNumber()`, `getEmail()`, `getPassword()` | `string` | Throw `OctopusApiException` if not set |
| `setHttpClient(ClientInterface)` / `getHttpClient()` | `self` / `ClientInterface` | Custom Guzzle client |
| `getAccount()` | `AccountDto` | Needs API key and account number |
| `getElectricityService()` | `ElectricityService` | |
| `getOctopusGraphQL()` | `OctopusGraphQL` | Needs account number, plus email/password or API key |

### `ElectricityService`

| Method | Returns |
|---|---|
| `getHalfHourReadings($from, $to, $pageSize = 25000, $orderBy = '-period', $groupBy = null)` | `array[]` of readings (kWh) |
| `getStandingCharges($tariffCode, $from = null, $to = null, $pageSize = 1500)` | `StandingChargeDto[]` |
| `getStandardUnitRates($tariffCode, $from = null, $to = null, $pageSize = 1500)` | `ElectricityUnitRateDto[]` |
| `getDayUnitRates($tariffCode, $from = null, $to = null, $pageSize = 1500)` | `ElectricityUnitRateDto[]` |
| `getNightUnitRates($tariffCode, $from = null, $to = null, $pageSize = 1500)` | `ElectricityUnitRateDto[]` |
| `getCurrentStandingCharge($tariffCode, $paymentMethod = 'DIRECT_DEBIT', $at = null)` | `?StandingChargeDto` |
| `getCurrentStandardUnitRate($tariffCode, $paymentMethod = 'DIRECT_DEBIT', $at = null)` | `?ElectricityUnitRateDto` |
| `getCurrentDayUnitRate($tariffCode, $paymentMethod = 'DIRECT_DEBIT', $at = null)` | `?ElectricityUnitRateDto` |
| `getCurrentNightUnitRate($tariffCode, $paymentMethod = 'DIRECT_DEBIT', $at = null)` | `?ElectricityUnitRateDto` |

Constants: `ORDER_BY_PERIOD`, `ORDER_BY_PERIOD_DESC`, `GROUP_BY_OPTIONS`, `PAYMENT_METHOD_DIRECT_DEBIT`,
`PAYMENT_METHOD_NON_DIRECT_DEBIT`, `MAX_CONSUMPTION_PAGE_SIZE` (25,000), `MAX_TARIFF_PAGE_SIZE` (1,500).

### `StandingChargeDto` and `ElectricityUnitRateDto`

| Method | Returns |
|---|---|
| `getValueIncVat()` | `float`, pence (per day or per kWh), including VAT |
| `getValueExcVat()` | `float`, pence, excluding VAT |
| `getValidFrom()` / `getValidTo()` | `?DateTime` (`null` = no limit) |
| `isValidForDateTime(DateTimeInterface)` | `bool` |
| `getPaymentMethod()` | `?string` |
| `isDirectDebit()` / `isNonDirectDebit()` | `bool` |

### `OctopusGraphQL`

| Method | Returns |
|---|---|
| `getToken()` | `string`, cached and renewed automatically |
| `getMeterDeviceId()` | `string`, cached |
| `getLiveConsumption($meterDeviceId = null)` | `int`, watts |
| `getLiveTelemetry($meterDeviceId = null)` | `TelemetryDto` |
| `query($query, $variables = [], $authenticated = true)` | `array`, the response's `data` |

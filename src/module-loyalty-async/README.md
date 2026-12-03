# Leat_LoyaltyAsync module

This module handles asynchronous integration between Magento and the Piggy.eu loyalty software. It extends the Leat_AsyncQueue module to provide specialized queue handling for Leat-related operations.

## Overview

LeatAsync is responsible for:
- Managing all Leat API communications through an asynchronous queue system
- Providing specialized queue types for different Leat API operations
- Ensuring reliable data synchronization between Magento and Leat
- Handling retry logic, error reporting, and performance optimization
- Providing builder services for common Leat integrations
- Supporting real-time validation and testing of the Leat connection

## Async Queue Implementation

To prevent data loss, the syncing process to Leat makes use of the AsyncQueue system.  
This queue sends any jobs waiting to Leat every fifteen minutes.  
The queue ensures all waiting jobs are executed in the order they were inserted in for a given customer.  
It does this by looking ahead in the queue and checking if there are any jobs that have not successfully completed.  

The only time the execution of a job is allowed to not be in a sequential order, is the existence of a 'contact_create' 
request. Any customer that has an outstanding contact_create request, will have all jobs skipped until this request is
completed.  

Upon the failure of a request, the queue will wait for a linearly increasing amount of time for a total of seven attempts.  
The first attempt will be instant, the second attempt two hours afterwards and the seventh attempt twenty-four hours
after the sixth. This delay is built in for cases where Leat is offline or in maintenance.  

To ensure errors in the queue are caught, every error is logged in the responsible request with a mail being sent out
to the shop manager every monday at 10 am if any errors have been reported.  
There is also a cron that runs on the first of every month to clear out all successful jobs. This is to prevent an
excessive amount of unnecessary data being stored for long periods of time.

When the job digester, or any other functionality that requires a connection with leat, fails to make a connection,
an email will be sent to the shop manager to have this issue investigated.

To allow for the addition of rate limiting, the Leat Client class has been overwritten. The primary reasoning for the
introduction of rate limiting is to reduce performance impact on both parties. To ensures the entire queue of jobs isn't
sent in the smallest timeframe possible, but spread out over a longer period of time. It would take
4500 jobs, at the rate of 5 per second to exceed the timeframe for the next cron to run. This is a figure that'd be 
improbable at the best of times, the only exception being when the leat:mass:create-contact command in run.  

It is also uncertain if the current Leat API has rate limiting built in or is planning on introducing this at some point
in the future, so having it as a 'just in case' isn't necessarily a bad thing.

## Architecture

### Queue Types
All interactions with the Leat API should follow a layered architecture:

1. **Queue Types** - Core API interaction logic 
2. **Builder Services** - Orchestration and job management
3. **Controllers/Blocks/UI Components** - Frontend interfaces

### AsyncQueue Types
- Create dedicated Type classes under `Leat\LoyaltyAsync\Model\Queue\Type\` for each API operation
- Extend `ContactType` or `LeatGenericType` based on the context
- Implement the `execute()` method with the actual API call logic
- Implement a static `getTypeCode()` method that returns the type code
- Implement the `prepareData()` method to process input data
- Register types in `di.xml` under the `RequestTypePool` configuration
- Example location: `Leat\LoyaltyAsync\Model\Queue\Type\Contact\Reward\RedeemReward`

### Builder Services
- Create Builder service classes for logical groupings of API operations
- Place these in `Leat\LoyaltyAsync\Model\Queue\Builder\Service\` directory
- Inject `LeatJobBuilder`, `RequestTypePool`, and other required dependencies
- Do NOT use ObjectManager directly for obtaining services
- For read-only operations (like listing data):
  - Create temporary jobs that are not saved to the database
  - Execute these jobs immediately for synchronous responses
- For write operations (like redeeming/creating):
  - Create persistent jobs saved to the database for traceability
  - Execute these jobs immediately when synchronous responses are needed
- Example location: `Leat\LoyaltyAsync\Model\Queue\Builder\Service\RewardBuilder`

### Integration Flow
1. Define Type classes for API operations
2. Register Types in di.xml
3. Create Builder service that uses these Types
4. Inject Builder service into controllers/blocks
5. Use the Builder service to perform operations

### Prohibited Practices
- DO NOT use ObjectManager directly
- DO NOT access the Leat API client directly from controllers or blocks
- DO NOT create AsyncQueue jobs without using the Builder services
- DO NOT bypass the AsyncQueue system for API operations

## Available Queue Types

- Contact
  - ContactCreate - Creates new contacts in Leat
  - ContactUpdate - Updates existing contact information
  - `Contact\Newsletter\Subscribe` / `Unsubscribe` (`newsletter_subscribe` / `newsletter_unsubscribe`) - Sets the
    contact's Leat subscription types to subscribed or unsubscribed. See [Newsletter sync](#newsletter-sync).
- Credit
  - Transaction - Records credit transactions
  - `Contact\Credit\EarnReward` (`earn_reward`) - Credits the fixed points of a claimed earning. Created through
    `EarnPointsBuilder::addEarnReward()`. Carries a deterministic transaction hash (customer + earning + period), so a
    retried job is skipped when Leat already has the transaction.
- Order
  - `Contact\Order\CreateAndProcess` - Submits a full order payload to the Leat Order API
  - `Contact\Order\Return\CreateAndProcess` - Submits a return (credit memo) payload to the Leat Returns API
  - OrderItemTransaction - Processes order items credit calculations (legacy mode)

## Service Layer

### ConnectionTester Service
- Provides real-time connection testing to the Leat API
- Validates API credentials (Personal Access Token and Shop UUID)
- Returns detailed connection status with error messages when applicable
- Supports multi-store configurations with store-specific credential testing
- Utilized by the admin UI for connection status display
- Returns connection information including company name and ID when successful

### Builder Services

- ContactBuilder - Handles contact creation and updates
- OrderBuilder - Manages order synchronization (legacy transaction mode). Only this legacy export honours the giftcard points
  exclusion setting (`leat/giftcard/disable_giftcard_points_exclusion`); the Order API export always sends giftcards
- **OrderApiBuilder** (`Builder/Service/OrderApiBuilder`) - Builds full order payloads for the Leat Order API.
  Resolves customer contact UUID, shop UUID, line items, discounts, charges, payments, and timestamps.
  Used by `Cron/Order/OrderExport` when Order API mode is enabled.
- **ReturnApiBuilder** (`Builder/Service/ReturnApiBuilder`) - Extends `OrderApiBuilder`. Builds return payloads from
  Magento credit memos, including return line items, positive adjustments, return-level discounts, and
  shipping/tax charges. Used by `Cron/Order/ReturnExport`.
- RewardBuilder - Handles reward operations (redeeming, crediting)

## Newsletter sync

Magento newsletter status is mirrored to Leat subscription types.

- `Observer\Newsletter\SubscriptionUpdate` listens (global scope, `etc/events.xml`) to
  `newsletter_subscriber_save_commit_after` and `newsletter_subscriber_delete_commit_after` and queues one
  `newsletter_subscribe` or `newsletter_unsubscribe` request per change.
- Status mapping: subscribed queues subscribe; unsubscribed, not active and deleted queue unsubscribe. Unconfirmed
  (double opt-in pending) and guest subscribers (no customer) queue nothing. Customers outside the configured customer
  group mapping are skipped.
- **Registration:** Magento saves the subscriber row before `customer_register_success`, so the subscribe event arrives
  before the Leat contact exists. The observer therefore does not require a contact UUID. The queued job runs after
  `CreateCustomer` has created the contact; if the contact is still missing, `NoContactException` triggers the usual
  contact creation retry. Customers who do not tick the newsletter box get no subscriber row and no job.
- **Which types:** *Stores > Configuration > Leat > Newsletter > Subscription types*
  (`leat/newsletter/subscription_types`, any scope) selects the Leat subscription types to change. Leave it empty to
  apply to all types. Options come from `$client->subscriptionTypes->list()` via the first enabled store's connection,
  so stores connected to different Leat accounts only see the first account's types.
- The request types only change types whose state differs from the wanted one.

## Job validation

A job normally waits while earlier jobs of the same customer are open. This module registers two exemptions in
`Leat\AsyncQueue\Model\ResourceModel\Job\BlockExemptions` (di.xml), which both the cron (`JobDigest::validateJob()`)
and the admin job grid use, so the two cannot disagree:
- `contact_create` (`Model/ResourceModel/ContactCreateExemption`): another job of the customer has an unsynced
  `contact_create` request; the contact has to be created first. A giftcard order job (with `create_and_process`)
  does not count, so a return of that order cannot run before the order is in Leat.
- `rejected_order` (`Model/ResourceModel/RejectedOrderExemption`): every earlier open job is only waiting on an admin
  because its order request ran out of retries (e.g. rejected by Leat).

## Cron Jobs

The module provides several scheduled tasks:
- **OrderExport** (`Cron/Order/OrderExport`) - Exports new orders to Leat. When Order API mode is enabled, uses
  `OrderApiBuilder` to submit full order payloads. Falls back to legacy per-item transactions when legacy mode is on.
  In Order API mode a giftcard order is **one job**: per giftcard unit `contact_create`, `giftcard_create`,
  `giftcard_transaction`, `giftcard_email`, then `create_and_process`. The customer gets the giftcards even when Leat
  rejects the order: they exist in Leat by then, the order is a sync problem for an admin. The giftcard items are flagged
  (`giftcard_exported_to_leat`) in the same DB transaction. `CreateAndProcess` fills in the line `result` from the
  transaction UUIDs on the order item when it runs. A retry skips the synced giftcard requests, so giftcards are never
  created twice.
- **Order already exists in Leat:** a `create_and_process` request has `"admin_export_suffix": ""` next to `order`.
  When Leat rejects the order with "An order already exists for that external identifier", an admin sets it (e.g.
  `ADMIN`; `_ADMIN` gives the same) on the request payload and resets the attempts. Every identifier of the order's
  own records (order, lines, discounts, charges and the references between them) is then sent as
  `1_000000053_24-MB01_ADMIN`; the product SKU and the `SHIPPING`/`TAX` charge definitions are left alone. On success
  the suffix is saved in `sales_order.leat_export_suffix`, and `ReturnApiBuilder` uses it to find the order and its
  lines for refunds. Only use it when the existing Leat order is a *different* order (e.g. another environment on the
  same Leat account, increment ids reused). If it is this same order (an earlier send went through but the response
  was lost), mark the request as synced instead: a suffix would put the order in Leat twice.
- **GiftcardProductExport** (`Cron/Order/GiftcardProductExport`) - Fallback: one job per giftcard unit for the orders
  `OrderExport` will not pick up (guests, legacy mode, order export disabled, customer outside the mapped groups,
  order already exported or older than 6 hours, status not allowed). Both crons claim an item with a row lock
  (`Model/ResourceModel/GiftcardOrderItem`) before adding requests. For such an order, `OrderExport` waits (at most
  2 hours) until the giftcard jobs have added their transaction UUIDs.
- **ReturnExport** (`Cron/Order/ReturnExport`) - Exports credit memos as returns to Leat. Processes credit memos
  created within a 6-hour window (`CREDITMEMO_RETRIEVAL_CUTOFF`), skips memos whose parent order was not exported
  to Leat, and marks each processed memo with `exported_to_leat = true`. Uses `ReturnApiBuilder`.
- ContactUpdate - Updates contact information
- CreditFalloff - Manages credit expiration logic
- CategoryExport (`Cron/Data/CategoryExport`) - Exports Magento categories to Leat in batches of 250. Tracks last
  successful run per shop UUID via `FlagManager` (`leat_category_export_last_run_{shopUUID}`). Full re-export once per
  week; incremental updates on subsequent runs.
- ProductExport (`Cron/Data/ProductExport`) - Exports Magento catalog products to Leat in batches of 100. Same
  flag-based tracking pattern as CategoryExport (`leat_product_export_last_run_{shopUUID}`).

Following these guidelines ensures consistent implementation, proper error handling, and traceable operations throughout the Leat integration.

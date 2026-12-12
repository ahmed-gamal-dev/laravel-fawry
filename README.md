# Laravel FawryPay

واجهة Laravel typed لاستدعاءات FawryPay: إنشاء طلب `PayAtFawry`، شحن رمز بطاقة محفوظ عبر `CARD` مباشرة أو عبر تدفق مصادقة 3DS، الاستعلام عن الحالة، الاسترداد، إلغاء الطلب غير المدفوع، إدارة الرموز والتحقق من إشعار الخادم v2. تظهر خيارات `MWALLET` و`VALU` و`CASH_ON_DELIVERY` في enum لكنها غير متحققة مع حساب تاجر.

تستخدم الحزمة Laravel HTTP client، وتبقي مفتاح التاجر على الخادم، وتعيد DTOs typed. نجاح HTTP لا يعني أن الدفع اكتمل؛ التطبيق المضيف هو المسؤول عن مطابقة الحالة والمبلغ واتخاذ قرار تنفيذ الطلب.

## المتطلبات

- PHP 8.2 أو أحدث.
- Laravel 11 أو 12 أو 13.
- `ext-bcmath` و`ext-json`.

## التثبيت

```sh
composer require ahmedgamal/laravel-fawry
php artisan vendor:publish --tag=fawry-config
```

يسجل Laravel `FawryServiceProvider` تلقائياً. يحقن التطبيق `AhmedGamal\Fawry\Fawry` في الخدمة أو controller؛ ولا تضيف الحزمة routes أو controllers إلى التطبيق.

## الإعداد

يوضع ملف الإعدادات المنشور في `config/fawry.php`. القيم في `.env.example` فارغة عمداً؛ أضف القيم السرية إلى بيئة الخادم لا إلى المستودع.

| مفتاح الإعداد | متغير البيئة | الافتراضي | الوصف |
| --- | --- | --- | --- |
| `environment` | `FAWRY_ENVIRONMENT` | `sandbox` | `sandbox` أو `production`. |
| `merchant_code` | `FAWRY_MERCHANT_CODE` | فارغ | رمز التاجر الصادر عن FawryPay. |
| `secure_key` | `FAWRY_SECURE_KEY` | فارغ | مفتاح التوقيع الخاص بالتاجر؛ لا ترسله إلى المتصفح ولا تسجله. |
| `currency` | `FAWRY_CURRENCY` | `EGP` | العملة الوحيدة المدعومة حالياً. |
| `language` | `FAWRY_LANGUAGE` | `en-gb` | `en-gb` أو `ar-eg`. |
| `timeout` | `FAWRY_TIMEOUT` | `30` | مهلة الطلب بالثواني. |
| `connect_timeout` | `FAWRY_CONNECT_TIMEOUT` | `10` | مهلة الاتصال بالثواني. |
| `base_url` | `FAWRY_BASE_URL` | حسب البيئة | أصل HTTPS اختياري للتجاوز؛ لا يقبل مساراً أو بيانات اعتماد أو query. |

الأصلان الافتراضيان هما `https://atfawry.fawrystaging.com` للـsandbox و`https://www.atfawry.com` للإنتاج. استخدم بيانات كل بيئة مع أصلها.

## مثال كامل: إنشاء طلب والتحقق من حالته والإشعار

ينشئ المثال طلب `PayAtFawry`، يعرض الرقم المرجعي، يستعلم عن الحالة، ثم يوضح معالجة إشعار الخادم. القيم التجارية يجب أن تأتي من سجل مصرح به وحسابات الخادم.

```php
use AhmedGamal\Fawry\Data\ChargeItem;
use AhmedGamal\Fawry\Data\ChargeRequest;
use AhmedGamal\Fawry\Data\Money;
use AhmedGamal\Fawry\Enums\OrderStatus;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Fawry;
use Illuminate\Http\Request;

public function createPayment(Fawry $fawry)
{
    $charge = $fawry->createCharge(new ChargeRequest(
        merchantRefNum: 'order-2026-001',
        paymentMethod: PaymentMethod::PayAtFawry,
        amount: Money::fromDecimal('250.00'),
        customerMobile: '01000000000',
        customerEmail: 'customer@example.test',
        description: 'Order payment',
        chargeItems: [
            new ChargeItem('item-1', 'Order item', Money::fromDecimal('250.00'), 1),
        ],
        customerProfileId: 'customer-42',
    ));

    $referenceNumber = $charge->referenceNumber;
    $status = $fawry->getPaymentStatus('order-2026-001');
    $isPaid = $status->orderStatus === OrderStatus::Paid;

    return compact('referenceNumber', 'status', 'isPaid');
}

public function notification(Request $request, Fawry $fawry)
{
    $verified = $fawry->handleNotification(
        $request->getContent(),
        $request->headers->all(),
    );

    // Reconcile merchantRefNumber, fawryRefNumber, status and expected amount.
    // Make state changes idempotent; acknowledge authenticated duplicates without reapplying them.
    return response()->noContent();
}
```

`referenceNumber` is the Fawry-issued customer-facing PayAtFawry reference; store it beside the merchant's `merchantRefNum`. Status inquiry takes the merchant reference, while refund and unpaid-order cancellation take the Fawry-issued reference. A successful response must still be checked for `orderStatus` and `statusCode`; the package does not fulfill orders or change application state.

## وصفات التوقيع

التوقيع digest سداسي عشري من SHA-256 عادي لقيم الحقول متصلة بالترتيب الموضح ثم مفتاح التاجر. ليس HMAC، ولا توجد فواصل. المبلغ داخل التوقيع بصيغة منزلتين عشريتين؛ `Money` يخزّن وحدات صحيحة صغرى ويولد الصيغة من دون حسابات floating-point.

| العملية | ترتيب الحقول |
| --- | --- |
| إنشاء charge العام لـ`PayAtFawry` | `merchantCode + merchantRefNum + customerProfileId (فارغ عند الغياب) + paymentMethod + amount (2dp) + secureKey` |
| شحن رمز `CARD` مباشرة | `merchantCode + merchantRefNum + customerProfileId + CARD + amount (2dp) + cardToken + cvv + secureKey` |
| شحن رمز `CARD` مع 3DS | `merchantCode + merchantRefNum + customerProfileId + CARD + amount (2dp) + cardToken + cvv + returnUrl + secureKey` |
| حالة الدفع | `merchantCode + merchantRefNumber + secureKey` |
| Refund | `merchantCode + referenceNumber + refundAmount (2dp) + reason (فارغ عند الغياب) + secureKey` |
| إلغاء طلب غير مدفوع | `orderRefNo + merchantAccount + lang + secureKey` |
| سرد رموز البطاقات | `merchantCode + customerProfileId + secureKey` |
| حذف رمز بطاقة | `merchantCode + customerProfileId + cardToken + secureKey` |
| إشعار الخادم v2 | `fawryRefNumber + merchantRefNumber + paymentAmount (2dp) + orderAmount (2dp) + orderStatus الأصلي + paymentMethod الأصلي + paymentRefrenceNumber (فارغ عند غيابه) + secureKey` |

تستخدم `chargeSavedCardToken()` وصفة `CARD` المباشرة مع الرمز و`cvv`، بينما يستخدم `chargeSavedCardToken3ds()` الوصفة التي تضيف `returnUrl` ويرسل `enable3DS=true`. يتطلب المساران `customerProfileId` غير فارغ وCVV نصياً من 3 أو 4 أرقام؛ تُرفض مكالمة الرمز وحده قبل النقل. لا تستنتج الحزمة 3DS من وجود الرمز. استجابة 3DS التي تحمل `nextAction` تعيد `AuthenticationAction` typed، وقد يكون `orderStatus` حينها `null`؛ تنفيذ إعادة التوجيه ليس إثباتاً للدفع. صفحة الدفع المستضافة لها مسار ووصفة مختلفان ولا تنفذهما هذه الحزمة.

وصفة charge العامة لا تعني أن مسارها أو توقيعها يعملان لكل طريقة دفع. أمثلة `MWALLET` المنشورة تختلف؛ تدفق R2P قد يوقّع `debitMobileWalletNo` ويستخدم `/ECommerceWeb/api/payments/charge`. يوجد تدفق `VALU` مستقل يرسل `valuCustomerCode`، كما أن تهجئة قيمة COD في enum غير متحققة. لا تغيّر الحزمة المسار أو التوقيع تلقائياً، وتظل الطرق الثلاث بحاجة إلى اختبار staging خاص بالتاجر.

في إشعار v2، يُوقّع النص الأصلي لـ`orderStatus` و`paymentMethod` قبل أي تحويل للحالة أو enum. تُقبل `PAYATFAWRY` و`PayAtFawry`، لكن تغيير حالة الأحرف مع إعادة استخدام التوقيع يفشل. الاسم المعتاد هو `merchantRefNumber`، ويُقبل alias `merchantRefNum` فقط وفق فحوص التعارض الموجودة. الاسم المنشور `paymentRefrenceNumber` اختياري، وتُستخدم سلسلة فارغة في التجزئة عند غيابه الحقيقي. لم يُتحقق من aliases مقابل تسليم تاجر فعلي.

## الأخطاء و`statusCode`

تُورث استثناءات الحزمة من `FawryException`. فشل HTTP ينتج `ApiException`، وكذلك يرفض العميل عملية عندما يعيد Fawry HTTP 200 لكن قيمة `statusCode` في الجسم ليست 200. تحمل `ApiException` قيمتي `providerStatusCode` و`providerStatusDescription` من دون وضع payload كامل أو بيانات اعتماد في رسالة الاستثناء. أخطاء JSON أو الحقول الإلزامية تنتج `InvalidResponseException`، وفشل توقيع الإشعار ينتج `InvalidSignatureException`.

الرمزان `9901` و`9919` من أمثلة التكامل، لكن تعذر التحقق منهما في البوابة الرسمية؛ يعامل العميل كل `statusCode` غير 200 كفشل، وهذه الأمثلة ليست قائمة كاملة بأخطاء Fawry.

تعامل مع الحالة المعلّقة أو الفاشلة حسب منطق التطبيق، ولا تعتبر النقل الناجح أو وصول الإشعار وحده دليلاً على تنفيذ الطلب. طابق المبلغ والمرجع وحالة Fawry مع الطلب المخزن قبل أي تنفيذ.

## ملاحظات أمنية

- لا تضع مفتاح التاجر في الشيفرة أو السجلات أو المتصفح. لا تسجل رموز البطاقات أو أرقام هواتف العملاء أو أجسام طلبات Fawry كاملة.
- لا تقبل بيانات البطاقة الحساسة على خادم التاجر؛ ذلك يدخل التطبيق المضيف في نطاق PCI. استخدم رمزاً محفوظاً صادراً عن مسار آمن أو صفحة Fawry المستضافة.
- تُقارن تواقيع الإشعارات بـ`hash_equals`، ويُرفض التوقيع المفقود أو غير السداسي عشري أو غير المطابق.
- لا تعيد الحزمة تلقائياً أي طلب يغيّر حالة الدفع؛ تحقّق من الحالة قبل إعادة المحاولة بعد انقطاع الاتصال.
- التوقيع وحده لا يمنع إعادة التشغيل، ولا يثبت وحده اكتمال الدفع أو يجيز تنفيذ الطلب. طابق مرجع التاجر ومرجع Fawry والمبلغ المتوقع والحالة مع الطلب المحلي. اجعل المعالجة idempotent، وأقرّ callback موثقاً سبق معالجته برد HTTP 200 فارغاً أو 204 من دون تطبيق تغيير الحالة مرة أخرى.

## نطاق الحزمة وحدودها

تغطي الحزمة استدعاءات الخادم المذكورة والتحقق من إشعار v2. لا تحتوي على migrations أو models أو routes أو controllers أو views أو jobs أو واجهة checkout. التطبيق المضيف يملك الطلب وحالته، ويتولى الصلاحيات، وحفظ المراجع، ومنع تكرار الإشعارات، ومطابقة المبالغ، وسياسة إعادة المحاولة. يظل التحقق من التوقيع منفصلاً عن قرار fulfillment.

يجب أن يستخدم دفع البطاقة رمزاً محفوظاً أو صفحة Fawry المستضافة. لا تنشئ الحزمة الرمز؛ مسار إنشائه المنشور يتطلب مدخلات بطاقة لا تقبلها هذه الحزمة. لا تختبر الحزمة اتصالاً بحساب تاجر حي ولا تدعي اعتماداً أو شراكة أو تأييداً من Fawry أو امتثالاً لـPCI.

## المصادر والقيود المعروفة

- [نظرة FawryPay الرسمية على server APIs](https://developer.fawrystaging.com/docs/server-apis/server-apis-overview) و[توثيق Server Notification v2 الرسمي](https://developer.fawrystaging.com/docs/sdks/payment-notifications/server-notification-v2): تعذر جلب الصفحتين بسبب فشل DNS/الاتصال في بيئة البناء.
- [توثيق البطاقة المباشرة و3DS لدى FawryPay، كما عُرض في mirror Context7](https://context7.com/websites/developer_fawrystaging/llms.txt): ترتيب token/CVV/return URL في وصفتي التوقيع ومثال `nextAction` من توثيق Fawry للـ3DS. لا يثبت قبول حساب تاجر لهذه الطلبات.
- [APIs.io: Payments OpenAPI](https://apis.io/apis/fawry/fawry-payments-api/) و[ملف OpenAPI المنشور](https://artifacts.apis.io/fawry/openapi/fawry-payments-api-openapi.yml): المسار ومضيفا البيئة وحقول charge العام ووصفة توقيعه.
- [APIs.io: Refunds OpenAPI](https://apis.io/apis/fawry/fawry-refunds-api/) و[ملف OpenAPI المنشور](https://artifacts.apis.io/fawry/openapi/fawry-refunds-api-openapi.yml): مسار refund وترتيب توقيعه.
- [APIs.io: Orders OpenAPI](https://apis.io/apis/fawry/fawry-orders-api/) و[ملف OpenAPI المنشور](https://artifacts.apis.io/fawry/openapi/fawry-orders-api-openapi.yml): الاستعلام عن الحالة وإلغاء الطلب غير المدفوع وترتيب التوقيع.
- [Postman collection: FawryPay Integration APIs](https://documenter.getpostman.com/view/18669092/2s935uG13d): أمثلة مسارات الشحن والحالة والاسترداد والإلغاء وإدارة الرموز.
- [Segma Fawry PHP SDK](https://github.com/segma12/fawry-php-sdk/blob/456cfbeb2a412657136812fb688a1747f83482cf/src/Fawry.php#L196-L227) و[Laravel Gulf Payments: token/3DS](https://github.com/ziadadel001/laravel_Gulf_payments/blob/4dbe42a01f8fed79e38b31bf7cb50023dc47d98d/src/Gateways/Fawry/FawryGateway.php#L566-L625) و[مراجع refund/cancel](https://github.com/ziadadel001/laravel_Gulf_payments/blob/4dbe42a01f8fed79e38b31bf7cb50023dc47d98d/src/Gateways/Fawry/FawryGateway.php#L267-L355): شواهد مستقلة وليست إثباتاً لقبول التاجر.
- [ArabNews gateways](https://github.com/arabnewscms/gateways/blob/21dcb674c9c93fcb0fd49e7fb7fba45e51754004/gateways/Payments/Fawry.php#L37-L113): مثال مستقل على اختلاف حقول ومسارات MWALLET وVALU وCOD.
- [Sarraf notification fixture](https://github.com/muhammedalaa1/sarraf/blob/9e4bc8f3ac72c44eb51ce813ba70f8f9eca8d142/fixtures/fawry/notification-paid.json#L1-L14) (مصطنع، وليس تسجيلاً من تاجر)، و[ترتيب الإلغاء البديل في Sarraf](https://github.com/muhammedalaa1/sarraf/blob/9e4bc8f3ac72c44eb51ce813ba70f8f9eca8d142/packages/fawry/src/signature.ts#L70-L76) و[ترتيب الإلغاء في Gulf Payments](https://github.com/ziadadel001/laravel_Gulf_payments/blob/4dbe42a01f8fed79e38b31bf7cb50023dc47d98d/src/Gateways/Fawry/FawryGateway.php#L677-L692) و[متحقق Cofa12](https://github.com/Cofa12/Payment-validator/blob/e779d4d7779e8a829ba7b70982c0d78d7555ea42/src/Gateways/Fawry/FawryNotificationValidator.php#L14-L111): مقارنات مستقلة لا تستبدل عقد التاجر الرسمي.
- [Fawry Node SDK](https://github.com/fawry-api/fawry-node/blob/master/index.js) و[دليل ثانوي لـNotification v2](https://github.com/QidarSarhan/mena-payops/blob/main/skills/mena-payops/references/fawry.md): تأييد ثانوي للإشعار؛ لا يحل محل توثيق التاجر الرسمي. أمثلة Postman والـfixtures العامة ليست captures من تاجر.

تظل هذه التفاصيل أسئلة staging: اختلاف aliases للاستجابة حسب العملية؛ رد HTTP 200 فارغ للإلغاء؛ توقيع واستجابة status؛ أنواع amounts في JSON؛ مسار/مضيف/collection الرموز؛ قبول direct CARD و3DS من التاجر؛ دعم شحن token من دون CVV لدى بعض العملاء الأقدم؛ وتهجئة مرجع charge على السلك (`merchantRefNum` مقابل `merchantRefNumber`). يظل ترتيب توقيع `orderRefNo` مرشحاً غير محسوم، كما أن أمثلة إلغاء غير المدفوع تختلف عن cancel-authorization. لا تُرسل الحزمة الاسمين معاً ولا تختار بديلاً تلقائياً. لم يُستخدم حساب تاجر ولم تُنفذ كتابات staging.

## الترخيص

MIT. راجع [LICENSE](LICENSE).

---

# Laravel FawryPay

A typed Laravel client for FawryPay server calls: create a `PayAtFawry` reference, directly charge a saved `CARD` token or start its 3DS authentication flow, inquire about status, refund, cancel an unpaid order, manage tokens, and verify server notifications v2. `MWALLET`, `VALU`, and `CASH_ON_DELIVERY` exist as enum options but are unverified with a merchant account.

The package uses Laravel's HTTP client, keeps merchant credentials server-side, and returns typed DTOs. HTTP success does not mean payment completion; the host application owns reconciliation and fulfillment decisions.

## Requirements

- PHP 8.2 or newer.
- Laravel 11, 12 or 13.
- `ext-bcmath` and `ext-json`.

## Installation

```sh
composer require ahmedgamal/laravel-fawry
php artisan vendor:publish --tag=fawry-config
```

Laravel auto-discovers `FawryServiceProvider`. Inject `AhmedGamal\Fawry\Fawry` into your service or controller; the package does not add application routes or controllers.

## Configuration

The published file is `config/fawry.php`. Values in `.env.example` are intentionally empty; provide secrets through the server environment, not source control.

| Config key | Environment variable | Default | Description |
| --- | --- | --- | --- |
| `environment` | `FAWRY_ENVIRONMENT` | `sandbox` | `sandbox` or `production`. |
| `merchant_code` | `FAWRY_MERCHANT_CODE` | empty | Merchant code issued by FawryPay. |
| `secure_key` | `FAWRY_SECURE_KEY` | empty | Merchant signing key; never send it to a browser or log it. |
| `currency` | `FAWRY_CURRENCY` | `EGP` | The only currently supported currency. |
| `language` | `FAWRY_LANGUAGE` | `en-gb` | `en-gb` or `ar-eg`. |
| `timeout` | `FAWRY_TIMEOUT` | `30` | HTTP timeout in seconds. |
| `connect_timeout` | `FAWRY_CONNECT_TIMEOUT` | `10` | Connection timeout in seconds. |
| `base_url` | `FAWRY_BASE_URL` | environment default | Optional HTTPS-origin override; paths, credentials and query strings are rejected. |

The default origins are `https://atfawry.fawrystaging.com` for sandbox and `https://www.atfawry.com` for production. Use credentials for the matching environment.

## Complete example: create, check status, verify notification

This creates a `PayAtFawry` charge, exposes its reference number, checks status, and shows server notification handling. Merchant data and amounts must come from an authorized application record and trusted server-side calculations.

```php
use AhmedGamal\Fawry\Data\ChargeItem;
use AhmedGamal\Fawry\Data\ChargeRequest;
use AhmedGamal\Fawry\Data\Money;
use AhmedGamal\Fawry\Enums\OrderStatus;
use AhmedGamal\Fawry\Enums\PaymentMethod;
use AhmedGamal\Fawry\Fawry;
use Illuminate\Http\Request;

public function createPayment(Fawry $fawry)
{
    $charge = $fawry->createCharge(new ChargeRequest(
        merchantRefNum: 'order-2026-001',
        paymentMethod: PaymentMethod::PayAtFawry,
        amount: Money::fromDecimal('250.00'),
        customerMobile: '01000000000',
        customerEmail: 'customer@example.test',
        description: 'Order payment',
        chargeItems: [
            new ChargeItem('item-1', 'Order item', Money::fromDecimal('250.00'), 1),
        ],
        customerProfileId: 'customer-42',
    ));

    $referenceNumber = $charge->referenceNumber;
    $status = $fawry->getPaymentStatus('order-2026-001');
    $isPaid = $status->orderStatus === OrderStatus::Paid;

    return compact('referenceNumber', 'status', 'isPaid');
}

public function notification(Request $request, Fawry $fawry)
{
    $verified = $fawry->handleNotification(
        $request->getContent(),
        $request->headers->all(),
    );

    // Reconcile merchantRefNumber, fawryRefNumber, status and expected amount.
    // Make state changes idempotent; acknowledge authenticated duplicates without reapplying them.
    return response()->noContent();
}
```

`referenceNumber` is Fawry's customer-facing reference; store it beside your own `merchantRefNum`. Status inquiry uses the merchant reference, while refund and unpaid-order cancellation use the Fawry-issued reference. Always inspect `orderStatus` and `statusCode`; the package does not fulfill orders or change application state.

## Signature recipes

Each signature is a lowercase hexadecimal plain SHA-256 digest of the listed field values concatenated in order, followed by the merchant secure key. This is not HMAC. Amounts in signatures use exactly two decimal places; `Money` stores integer minor units and formats without floating-point arithmetic.

| Operation | Ordered values |
| --- | --- |
| Generic `PayAtFawry` charge | `merchantCode + merchantRefNum + customerProfileId (empty if absent) + paymentMethod + amount (2dp) + secureKey` |
| Direct saved-token `CARD` | `merchantCode + merchantRefNum + customerProfileId + CARD + amount (2dp) + cardToken + cvv + secureKey` |
| 3DS saved-token `CARD` | `merchantCode + merchantRefNum + customerProfileId + CARD + amount (2dp) + cardToken + cvv + returnUrl + secureKey` |
| Payment status | `merchantCode + merchantRefNumber + secureKey` |
| Refund | `merchantCode + referenceNumber + refundAmount (2dp) + reason (empty if absent) + secureKey` |
| Cancel unpaid order | `orderRefNo + merchantAccount + lang + secureKey` |
| List card tokens | `merchantCode + customerProfileId + secureKey` |
| Delete card token | `merchantCode + customerProfileId + cardToken + secureKey` |
| Server notification v2 | `fawryRefNumber + merchantRefNumber + paymentAmount (2dp) + orderAmount (2dp) + original orderStatus + original paymentMethod + paymentRefrenceNumber (empty if absent) + secureKey` |

`chargeSavedCardToken()` uses the direct `CARD` recipe; `chargeSavedCardToken3ds()` adds `returnUrl` and sends `enable3DS=true`. Both require a nonempty `customerProfileId` and a 3- or 4-digit CVV string; token-only calls fail before transport. 3DS is an explicit method, never inferred from the token. A `nextAction` response is returned as a typed `AuthenticationAction`; `orderStatus` may be `null` while authentication is pending. A redirect is not payment. Hosted checkout has a different request/signature flow and is outside this package.

The generic charge path and recipe do not establish that one request works for every payment method. Published `MWALLET` examples differ; R2P may sign `debitMobileWalletNo` and use `/ECommerceWeb/api/payments/charge`. An independently inspectable `VALU` flow sends `valuCustomerCode`; the `CASH_ON_DELIVERY` enum spelling is unverified. These methods need merchant-specific staging confirmation; the package does not switch routes or signatures automatically.

For notification v2 the original signed `orderStatus` and `paymentMethod` strings are hashed before mapping. Both `PAYATFAWRY` and the existing `PayAtFawry` spelling are accepted, but a case-only change with the original digest fails. The payload's `merchantRefNumber` is accepted, with the existing `merchantRefNum` alias checks preserved. The published typo `paymentRefrenceNumber` is optional and contributes an empty string only when absent. These names still need confirmation from a real merchant delivery.

## Errors and `statusCode`

Package exceptions extend `FawryException`. HTTP failures raise `ApiException`; the client also rejects HTTP 200 responses whose body has a `statusCode` other than 200. `ApiException` exposes `providerStatusCode` and `providerStatusDescription` without placing a complete payload or credentials in its message. Malformed JSON or required fields raise `InvalidResponseException`; notification signature failures raise `InvalidSignatureException`.

Codes such as `9901` and `9919` were supplied as integration examples but could not be verified against the official portal. The client treats every non-200 `statusCode` as a failure; these examples are not an exhaustive list of Fawry error codes.

Handle pending and failed states in your application, and do not treat transport success or notification delivery alone as proof of fulfillment. Reconcile the Fawry status, reference and amount against your persisted order before acting.

## Security notes

- Keep the merchant key out of source, logs and browser code. Do not log saved tokens, customer phone numbers or complete Fawry request/response bodies.
- Do not accept sensitive payment-card data on the merchant server; doing so brings the host application into PCI scope. Use a saved token from a secure flow or Fawry-hosted checkout.
- Notification signatures are compared with `hash_equals`; missing, malformed and incorrect signatures fail closed.
- The package never automatically retries a payment-state mutation. Reconcile status before retrying after a connection failure.
- A signature alone does not prevent replay, establish payment completion, or authorize fulfillment. Reconcile the merchant reference, Fawry reference, expected amount and status to the local order. Make callback processing idempotent; acknowledge an authenticated duplicate with an empty HTTP 200 or 204 without applying the state change again.

## Package scope and limitations

The package implements the listed server calls and notification v2 verification. It contains no migrations, models, routes, controllers, views, jobs or checkout UI. The host application owns order state and is responsible for authorization, reference persistence, notification deduplication, amount reconciliation and retry policy. Signature verification remains separate from fulfillment decisions.

Card payments must use a saved token or Fawry-hosted checkout. The package does not create tokens; the documented token-creation flow requires card inputs that this package intentionally does not accept. The package has not been tested with a live merchant account and does not claim Fawry affiliation, partnership, endorsement or PCI compliance.

## Sources and known limitations

- [Official FawryPay server API overview](https://developer.fawrystaging.com/docs/server-apis/server-apis-overview) and [official Server Notification v2 documentation](https://developer.fawrystaging.com/docs/sdks/payment-notifications/server-notification-v2): both pages failed DNS/connection retrieval in the build environment.
- [FawryPay direct-card and 3DS docs mirrored by Context7](https://context7.com/websites/developer_fawrystaging/llms.txt): token/CVV/return URL signature order and the documented 3DS `nextAction` shape. This does not establish merchant acceptance.
- [APIs.io: Payments OpenAPI](https://apis.io/apis/fawry/fawry-payments-api/) and [published OpenAPI document](https://artifacts.apis.io/fawry/openapi/fawry-payments-api-openapi.yml): generic charge path, origins, fields and generic signature recipe.
- [APIs.io: Refunds OpenAPI](https://apis.io/apis/fawry/fawry-refunds-api/) and [published OpenAPI document](https://artifacts.apis.io/fawry/openapi/fawry-refunds-api-openapi.yml): refund path and signature order.
- [APIs.io: Orders OpenAPI](https://apis.io/apis/fawry/fawry-orders-api/) and [published OpenAPI document](https://artifacts.apis.io/fawry/openapi/fawry-orders-api-openapi.yml): status inquiry, unpaid cancellation and cancellation signature order.
- [Postman collection: FawryPay Integration APIs](https://documenter.getpostman.com/view/18669092/2s935uG13d): charge, status, refund, cancel and token-management request examples.
- [Segma Fawry PHP SDK](https://github.com/segma12/fawry-php-sdk/blob/456cfbeb2a412657136812fb688a1747f83482cf/src/Fawry.php#L196-L227), [Laravel Gulf Payments token/3DS example](https://github.com/ziadadel001/laravel_Gulf_payments/blob/4dbe42a01f8fed79e38b31bf7cb50023dc47d98d/src/Gateways/Fawry/FawryGateway.php#L566-L625), and its [refund/cancel reference example](https://github.com/ziadadel001/laravel_Gulf_payments/blob/4dbe42a01f8fed79e38b31bf7cb50023dc47d/src/Gateways/Fawry/FawryGateway.php#L267-L355): independent examples, not proof of merchant acceptance.
- [ArabNews gateways](https://github.com/arabnewscms/gateways/blob/21dcb674c9c93fcb0fd49e7fb7fba45e51754004/gateways/Payments/Fawry.php#L37-L113): an independent example of method-specific MWALLET, VALU and COD fields and paths.
- [Sarraf notification fixture](https://github.com/muhammedalaa1/sarraf/blob/9e4bc8f3ac72c44eb51ce813ba70f8f9eca8d142/fixtures/fawry/notification-paid.json#L1-L14) (synthetic, not a merchant capture), its [alternative cancel signature order](https://github.com/muhammedalaa1/sarraf/blob/9e4bc8f3ac72c44eb51ce813ba70f8f9eca8d142/packages/fawry/src/signature.ts#L70-L76), the [Gulf Payments cancel order](https://github.com/ziadadel001/laravel_Gulf_payments/blob/4dbe42a01f8fed79e38b31bf7cb50023dc47d98d/src/Gateways/Fawry/FawryGateway.php#L677-L692), and the [Cofa12 validator](https://github.com/Cofa12/Payment-validator/blob/e779d4d7779e8a829ba7b70982c0d78d7555ea42/src/Gateways/Fawry/FawryNotificationValidator.php#L14-L111): independent comparisons, not substitutes for the merchant contract.
- [Fawry Node SDK](https://github.com/fawry-api/fawry-node/blob/master/index.js) and [secondary Notification v2 guide](https://github.com/QidarSarhan/mena-payops/blob/main/skills/mena-payops/references/fawry.md): secondary corroboration for notification signing; neither replaces official merchant documentation. Public Postman examples and synthetic fixtures are not merchant captures.

Remaining staging questions: operation-specific response aliases; empty HTTP 200 for cancel; status response signature/recipe; JSON amount types; card-token list collection and host; whether older CVV-less token charging is a supported merchant contract; direct CARD/3DS request acceptance; charge reference spelling (`merchantRefNum` versus `merchantRefNumber`); and the unpaid-cancel `orderRefNo` signature order. The latter remains a candidate and must not be confused with the separate cancel-authorization endpoint. The package never sends both reference spellings or automatically falls back. No merchant account was used and no staging writes were made.

## License

MIT. See [LICENSE](LICENSE).

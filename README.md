# Laravel FawryPay

واجهة Laravel typed لخدمات FawryPay المصرية: إنشاء طلب دفع ورقم مرجعي، الدفع بالمحفظة أو Valu أو الدفع عند الاستلام، استخدام رمز بطاقة محفوظ، الاستعلام عن الحالة، الاسترداد، إلغاء الطلب غير المدفوع، وإدارة الرموز والتحقق من إشعار الخادم v2.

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
    $status = $fawry->getPaymentStatus($charge->merchantRefNumber);
    $isPaid = $status->orderStatus === OrderStatus::Paid;

    return compact('referenceNumber', 'status', 'isPaid');
}

public function notification(Request $request, Fawry $fawry)
{
    $verified = $fawry->handleNotification(
        $request->getContent(),
        $request->headers->all(),
    );

    // Match the verified merchant reference, amount and state to your own order.
    return response()->noContent();
}
```

`referenceNumber` is the customer-facing PayAtFawry reference. Store it alongside the merchant reference. A successful response must still be checked for `orderStatus` and `statusCode`; the package does not fulfill orders or change application state.

## وصفات التوقيع

التوقيع digest سداسي عشري من SHA-256 عادي لقيم الحقول متصلة بالترتيب الموضح ثم مفتاح التاجر. ليس HMAC، ولا توجد فواصل. المبلغ داخل التوقيع بصيغة منزلتين عشريتين؛ `Money` يخزّن وحدات صحيحة صغرى ويولد الصيغة من دون حسابات floating-point.

| العملية | ترتيب الحقول |
| --- | --- |
| إنشاء charge | `merchantCode + merchantRefNum + customerProfileId (فارغ عند الغياب) + paymentMethod + amount (2dp) + secureKey` |
| حالة الدفع | `merchantCode + merchantRefNumber + secureKey` |
| Refund | `merchantCode + referenceNumber + refundAmount (2dp) + reason (فارغ عند الغياب) + secureKey` |
| إلغاء طلب غير مدفوع | `orderRefNo + merchantAccount + lang + secureKey` |
| سرد رموز البطاقات | `merchantCode + customerProfileId + secureKey` |
| حذف رمز بطاقة | `merchantCode + customerProfileId + cardToken + secureKey` |
| إشعار الخادم v2 | `fawryRefNumber + merchantRefNumber + paymentAmount (2dp) + orderAmount (2dp) + orderStatus + paymentMethod + paymentRefrenceNumber (فارغ عند غيابه) + secureKey` |

تستخدم الحزمة وصف charge المنشور في OpenAPI الذي لا يضيف `cardToken` إلى التوقيع. بعض مكتبات العملاء تضيفه؛ لذلك تظل وصفة شحن الرمز المحفوظ غير مؤكدة حتى التحقق من توثيق التاجر أو بيئة Fawry الفعلية. ولا تنشئ الحزمة رموزاً عبر إرسال بيانات البطاقة إلى الخادم.

في إشعار v2، اسم الحقل المتوقع في payload هو `merchantRefNumber`، مع قبول `merchantRefNum` كاسم بديل للتوافق مع مصادر SDK الأقدم. الحقل المنشور باسم `paymentRefrenceNumber` يحتفظ بالتهجئة التي تعرضها مصادر Fawry الثانوية، ويكون فارغاً عند غيابه. لم يتسن التحقق من هذه التفاصيل مقابل بوابة Fawry الرسمية أثناء البناء.

## الأخطاء و`statusCode`

تُورث استثناءات الحزمة من `FawryException`. فشل HTTP ينتج `ApiException`، وكذلك يرفض العميل عملية عندما يعيد Fawry HTTP 200 لكن قيمة `statusCode` في الجسم ليست 200. تحمل `ApiException` قيمتي `providerStatusCode` و`providerStatusDescription` من دون وضع payload كامل أو بيانات اعتماد في رسالة الاستثناء. أخطاء JSON أو الحقول الإلزامية تنتج `InvalidResponseException`، وفشل توقيع الإشعار ينتج `InvalidSignatureException`.

الرمزان `9901` و`9919` من أمثلة التكامل، لكن تعذر التحقق منهما في البوابة الرسمية؛ يعامل العميل كل `statusCode` غير 200 كفشل، وهذه الأمثلة ليست قائمة كاملة بأخطاء Fawry.

تعامل مع الحالة المعلّقة أو الفاشلة حسب منطق التطبيق، ولا تعتبر النقل الناجح أو وصول الإشعار وحده دليلاً على تنفيذ الطلب. طابق المبلغ والمرجع وحالة Fawry مع الطلب المخزن قبل أي تنفيذ.

## ملاحظات أمنية

- لا تضع مفتاح التاجر في الشيفرة أو السجلات أو المتصفح. لا تسجل رموز البطاقات أو أرقام هواتف العملاء أو أجسام طلبات Fawry كاملة.
- لا تقبل بيانات البطاقة الحساسة على خادم التاجر؛ ذلك يدخل التطبيق المضيف في نطاق PCI. استخدم رمزاً محفوظاً صادراً عن مسار آمن أو صفحة Fawry المستضافة.
- تُقارن تواقيع الإشعارات بـ`hash_equals`، ويُرفض التوقيع المفقود أو غير السداسي عشري أو غير المطابق.
- لا تعيد الحزمة تلقائياً أي طلب يغيّر حالة الدفع؛ تحقّق من الحالة قبل إعادة المحاولة بعد انقطاع الاتصال.
- التوقيع لا يمنع إعادة تشغيل إشعار صحيح. على التطبيق المضيف تنفيذ منع التكرار والتحقق من ملكية الطلب.

## نطاق الحزمة وحدودها

تغطي الحزمة استدعاءات الخادم المذكورة والتحقق من إشعار v2. لا تحتوي على migrations أو models أو routes أو controllers أو views أو jobs أو واجهة checkout. التطبيق المضيف يملك الطلب وحالته، ويتولى الصلاحيات، وحفظ المراجع، ومنع تكرار الإشعارات، ومطابقة المبالغ، وسياسة إعادة المحاولة.

يجب أن يستخدم دفع البطاقة رمزاً محفوظاً أو صفحة Fawry المستضافة. لا تنشئ الحزمة الرمز؛ مسار إنشائه المنشور يتطلب مدخلات بطاقة لا تقبلها هذه الحزمة. لا تختبر الحزمة اتصالاً بحساب تاجر حي ولا تدعي اعتماداً أو شراكة أو تأييداً من Fawry أو امتثالاً لـPCI.

## المصادر والقيود المعروفة

- [نظرة FawryPay الرسمية على server APIs](https://developer.fawrystaging.com/docs/server-apis/server-apis-overview) و[توثيق Server Notification v2 الرسمي](https://developer.fawrystaging.com/docs/sdks/payment-notifications/server-notification-v2): تعذر جلب الصفحتين بسبب فشل DNS/الاتصال في بيئة البناء.
- [APIs.io: Payments OpenAPI](https://apis.io/apis/fawry/fawry-payments-api/) و[ملف OpenAPI المنشور](https://artifacts.apis.io/fawry/openapi/fawry-payments-api-openapi.yml): المسار ومضيفا البيئة وحقول الشحن ووصفة توقيعه.
- [APIs.io: Refunds OpenAPI](https://apis.io/apis/fawry/fawry-refunds-api/) و[ملف OpenAPI المنشور](https://artifacts.apis.io/fawry/openapi/fawry-refunds-api-openapi.yml): مسار refund وترتيب توقيعه.
- [APIs.io: Orders OpenAPI](https://apis.io/apis/fawry/fawry-orders-api/) و[ملف OpenAPI المنشور](https://artifacts.apis.io/fawry/openapi/fawry-orders-api-openapi.yml): الاستعلام عن الحالة وإلغاء الطلب غير المدفوع وترتيب التوقيع.
- [Postman collection: FawryPay Integration APIs](https://documenter.getpostman.com/view/18669092/2s935uG13d): أمثلة مسارات الشحن والحالة والاسترداد والإلغاء وإدارة الرموز.
- [Fawry Node SDK](https://github.com/fawry-api/fawry-node/blob/master/index.js) و[دليل ثانوي لـNotification v2](https://github.com/QidarSarhan/mena-payops/blob/main/skills/mena-payops/references/fawry.md): تأييد ثانوي لصيغة الإشعار؛ لا يحل محل توثيق التاجر الرسمي.

لا تزال وصفة توقيع charge باستخدام رمز محفوظ، والاسم الفعلي لمسار سرد الرموز (`cardToken` في Postman مقابل `customerTokenList` في مصادر أخرى)، وأسماء الحقول الفعلية لإشعار التاجر تفاصيل تحتاج تأكيداً من حساب FawryPay. اخترت مسار `cardToken` لأن Postman ومكتبتين مستقلتين تعرضانه؛ ويُقبل `customerTokenList` كحقل استجابة. لم يُجرَ اختبار بحساب تاجر حي.

## الترخيص

MIT. راجع [LICENSE](LICENSE).

---

# Laravel FawryPay

A typed Laravel client for Egypt's FawryPay server APIs: create a charge and reference number, collect via wallet, Valu or cash on delivery, charge a saved card token, inquire about status, refund, cancel an unpaid order, manage tokens, and verify server notifications v2.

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
    $status = $fawry->getPaymentStatus($charge->merchantRefNumber);
    $isPaid = $status->orderStatus === OrderStatus::Paid;

    return compact('referenceNumber', 'status', 'isPaid');
}

public function notification(Request $request, Fawry $fawry)
{
    $verified = $fawry->handleNotification(
        $request->getContent(),
        $request->headers->all(),
    );

    // Match the verified merchant reference, amount and state to your own order.
    return response()->noContent();
}
```

`referenceNumber` is the customer-facing PayAtFawry reference. Store it with your merchant reference. Always inspect `orderStatus` and `statusCode`; the package does not fulfill orders or change application state.

## Signature recipes

Each signature is a lowercase hexadecimal plain SHA-256 digest of the listed field values concatenated in order, followed by the merchant secure key. This is not HMAC. Amounts in signatures use exactly two decimal places; `Money` stores integer minor units and formats without floating-point arithmetic.

| Operation | Ordered values |
| --- | --- |
| Create charge | `merchantCode + merchantRefNum + customerProfileId (empty if absent) + paymentMethod + amount (2dp) + secureKey` |
| Payment status | `merchantCode + merchantRefNumber + secureKey` |
| Refund | `merchantCode + referenceNumber + refundAmount (2dp) + reason (empty if absent) + secureKey` |
| Cancel unpaid order | `orderRefNo + merchantAccount + lang + secureKey` |
| List card tokens | `merchantCode + customerProfileId + secureKey` |
| Delete card token | `merchantCode + customerProfileId + cardToken + secureKey` |
| Server notification v2 | `fawryRefNumber + merchantRefNumber + paymentAmount (2dp) + orderAmount (2dp) + orderStatus + paymentMethod + paymentRefrenceNumber (empty if absent) + secureKey` |

The package implements the published OpenAPI charge recipe, which omits `cardToken`. Some client libraries include it, so the saved-token charge recipe remains unconfirmed until checked against merchant documentation or Fawry's environment. The package does not create tokens by sending payment card data to the server.

For notification v2 the payload key used is `merchantRefNumber`; `merchantRefNum` is also accepted as an alias for older SDK payloads. The published field spelling `paymentRefrenceNumber` is retained and treated as empty when absent. These details could not be verified against Fawry's official portal during this build.

## Errors and `statusCode`

Package exceptions extend `FawryException`. HTTP failures raise `ApiException`; the client also rejects HTTP 200 responses whose body has a `statusCode` other than 200. `ApiException` exposes `providerStatusCode` and `providerStatusDescription` without placing a complete payload or credentials in its message. Malformed JSON or required fields raise `InvalidResponseException`; notification signature failures raise `InvalidSignatureException`.

Codes such as `9901` and `9919` were supplied as integration examples but could not be verified against the official portal. The client treats every non-200 `statusCode` as a failure; these examples are not an exhaustive list of Fawry error codes.

Handle pending and failed states in your application, and do not treat transport success or notification delivery alone as proof of fulfillment. Reconcile the Fawry status, reference and amount against your persisted order before acting.

## Security notes

- Keep the merchant key out of source, logs and browser code. Do not log saved tokens, customer phone numbers or complete Fawry request/response bodies.
- Do not accept sensitive payment-card data on the merchant server; doing so brings the host application into PCI scope. Use a saved token from a secure flow or Fawry-hosted checkout.
- Notification signatures are compared with `hash_equals`; missing, malformed and incorrect signatures fail closed.
- The package never automatically retries a payment-state mutation. Reconcile status before retrying after a connection failure.
- A valid signature does not prevent notification replay. The host application must deduplicate deliveries and authorize the referenced order.

## Package scope and limitations

The package implements the listed server calls and notification v2 verification. It contains no migrations, models, routes, controllers, views, jobs or checkout UI. The host application owns order state and is responsible for authorization, reference persistence, notification deduplication, amount reconciliation and retry policy.

Card payments must use a saved token or Fawry-hosted checkout. The package does not create tokens; the documented token-creation flow requires card inputs that this package intentionally does not accept. The package has not been tested with a live merchant account and does not claim Fawry affiliation, partnership, endorsement or PCI compliance.

## Sources and known limitations

- [Official FawryPay server API overview](https://developer.fawrystaging.com/docs/server-apis/server-apis-overview) and [official Server Notification v2 documentation](https://developer.fawrystaging.com/docs/sdks/payment-notifications/server-notification-v2): both pages failed DNS/connection retrieval in the build environment.
- [APIs.io: Payments OpenAPI](https://apis.io/apis/fawry/fawry-payments-api/) and [published OpenAPI document](https://artifacts.apis.io/fawry/openapi/fawry-payments-api-openapi.yml): charge path, environment origins, fields and charge signature recipe.
- [APIs.io: Refunds OpenAPI](https://apis.io/apis/fawry/fawry-refunds-api/) and [published OpenAPI document](https://artifacts.apis.io/fawry/openapi/fawry-refunds-api-openapi.yml): refund path and signature order.
- [APIs.io: Orders OpenAPI](https://apis.io/apis/fawry/fawry-orders-api/) and [published OpenAPI document](https://artifacts.apis.io/fawry/openapi/fawry-orders-api-openapi.yml): status inquiry, unpaid cancellation and cancellation signature order.
- [Postman collection: FawryPay Integration APIs](https://documenter.getpostman.com/view/18669092/2s935uG13d): charge, status, refund, cancel and token-management request examples.
- [Fawry Node SDK](https://github.com/fawry-api/fawry-node/blob/master/index.js) and [secondary Notification v2 guide](https://github.com/QidarSarhan/mena-payops/blob/main/skills/mena-payops/references/fawry.md): secondary corroboration for notification signing; neither replaces official merchant documentation.

The saved-token charge signature, the actual token-list path (`cardToken` in Postman versus `customerTokenList` in some sources), and notification field names still need confirmation from a FawryPay merchant account. The implementation uses the `cardToken` path because Postman and two independent client libraries show it; `customerTokenList` is accepted as a response property. No live merchant test was run.

## License

MIT. See [LICENSE](LICENSE).

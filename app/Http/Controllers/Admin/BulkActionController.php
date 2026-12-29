<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Combo;
use App\Models\Customer;
use App\Models\DeliveryRate;
use App\Models\DeliveryZone;
use App\Models\Faq;
use App\Models\HeroSlide;
use App\Models\Order;
use App\Models\PaykariComboEnquiry;
use App\Models\PaykariComboEnquiryItem;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\SupportTicket;
use App\Models\VendorCustomer;
use App\Models\WholesaleEnquiry;
use App\Services\InsufficientStockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One action on several ticked rows of an admin list (admin/partials/bulk-bar).
 * Every row goes through the same code as the single-row button, so its rules
 * (stock, protected orders, …) also hold here. Rows that cannot change are
 * skipped and named in the message.
 */
class BulkActionController extends Controller
{
    private const ON_OFF = ['on' => 'সক্রিয় করুন', 'off' => 'নিষ্ক্রিয় করুন'];

    private const DELETE = ['delete' => 'মুছুন'];

    private const MODELS = [
        'products'         => Product::class,
        'categories'       => Category::class,
        'combos'           => Combo::class,
        'faqs'             => Faq::class,
        'reviews'          => Review::class,
        'product-reviews'  => ProductReview::class,
        'hero-slides'      => HeroSlide::class,
        'delivery-zones'   => DeliveryZone::class,
        'delivery-rates'   => DeliveryRate::class,
        'customers'        => Customer::class,
        'vendor-customers' => VendorCustomer::class,
        'orders'           => Order::class,
        'orders-trash'     => Order::class,
        'enquiries'        => WholesaleEnquiry::class,
        'combo-enquiries'  => PaykariComboEnquiry::class,
        'support-tickets'  => SupportTicket::class,
        'return-requests'  => ReturnRequest::class,
    ];

    /** Actions offered on a list: key => button text. */
    public static function actions(string $list): array
    {
        $status = fn (array $labels) => collect($labels)->mapWithKeys(fn ($label, $key) => ["status:{$key}" => "অবস্থা: {$label}"])->all();

        return match ($list) {
            'products' => self::ON_OFF + [
                'retail:on' => 'খুচরায় দেখান', 'retail:off' => 'খুচরা থেকে সরান',
                'wholesale:on' => 'পাইকারিতে দেখান', 'wholesale:off' => 'পাইকারি থেকে সরান',
            ] + self::DELETE,
            'product-reviews'  => ['approve' => 'অনুমোদন করুন', 'pending' => 'পেন্ডিং করুন'] + self::DELETE,
            'vendor-customers' => self::ON_OFF,
            'orders'           => $status(['pending' => 'অপেক্ষায়', 'confirmed' => 'নিশ্চিত', 'processing' => 'প্রসেসিং', 'shipped' => 'শিপড', 'delivered' => 'ডেলিভারড', 'cancelled' => 'বাতিল']) + self::DELETE,
            'orders-trash'     => ['restore' => 'পুনরুদ্ধার করুন'] + (auth()->user()?->isSuperAdmin() ? ['delete' => 'স্থায়ীভাবে মুছুন'] : []),
            'enquiries', 'combo-enquiries' => $status(WholesaleEnquiry::statuses()) + self::DELETE,
            'support-tickets'  => $status(['open' => 'খোলা', 'closed' => 'বন্ধ']),
            'return-requests'  => $status(['pending' => 'অপেক্ষায়', 'approved' => 'অনুমোদিত', 'rejected' => 'প্রত্যাখ্যাত', 'completed' => 'সম্পন্ন']),
            default            => self::ON_OFF + self::DELETE,
        };
    }

    public function __invoke(Request $request, string $list)
    {
        abort_unless(isset(self::MODELS[$list]), 404);

        $data = $request->validate([
            'ids'           => ['required', 'array', 'max:200'],
            'ids.*'         => ['integer'],
            'action'        => ['required', 'string', Rule::in(array_keys(self::actions($list)))],
            'delete_reason' => ['nullable', 'string', 'max:500'],
        ], ['ids.required' => 'অন্তত একটি বেছে নিন।', 'action.*' => 'কী করবেন সেটি বেছে নিন।']);

        $query = self::MODELS[$list]::query();
        if ($list === 'orders-trash') {
            $query->onlyTrashed();
        }

        $done = 0;
        $kept = [];
        foreach ($query->whereIn('id', $data['ids'])->orderBy('id')->get() as $row) {
            try {
                $reason = $this->run($request, $list, $data['action'], $row);
            } catch (InsufficientStockException $e) {
                $reason = $e->getMessage();
            } catch (ValidationException $e) {
                $reason = $e->validator->errors()->first();
            }
            $reason === null ? $done++ : $kept[] = $this->name($row).' ('.$reason.')';
        }

        $response = back();
        if ($done) {
            $response->with('success', "{$done}টিতে করা হয়েছে: ".self::actions($list)[$data['action']].'।');
        }
        if ($kept) {
            $response->with('error', count($kept).'টিতে করা যায়নি: '.implode(', ', $kept).'।');
        }

        return $done || $kept ? $response : $response->with('error', 'নির্বাচিত কিছু পাওয়া যায়নি।');
    }

    /** Null when done, otherwise why this row was left as it is. */
    private function run(Request $request, string $list, string $action, Model $row): ?string
    {
        [$verb, $value] = array_pad(explode(':', $action, 2), 2, null);

        if ($verb === 'delete') {
            return $this->delete($request, $list, $row);
        }
        if ($list === 'orders-trash') {
            return $this->single(fn () => app(OrderController::class)->restore($row->id));
        }
        if ($list === 'orders') {
            app(OrderController::class)->changeStatus($row, $value, (string) $row->payment_status);

            return null;
        }
        if ($list === 'products') {
            $field = ['retail' => 'show_in_retail', 'wholesale' => 'show_in_wholesale'][$verb] ?? 'is_active';
            $change = Request::create('/', 'PATCH', [$field => ($value ?? $verb) === 'on']);
            $change->setUserResolver($request->getUserResolver());
            app(ProductController::class)->quickUpdate($change, $row);

            return null;
        }

        $row->update(match (true) {
            $verb === 'status'            => ['status' => $value],
            $list === 'product-reviews'   => ['is_approved' => $verb === 'approve'],
            $list === 'vendor-customers'  => ['status' => $verb === 'on' ? 'active' : 'inactive'],
            default                       => ['is_active' => $verb === 'on'],
        });

        return null;
    }

    private function delete(Request $request, string $list, Model $row): ?string
    {
        // Deleting a product also deletes the enquiries customers sent about it.
        if ($list === 'products' && (WholesaleEnquiry::where('product_id', $row->id)->exists()
            || PaykariComboEnquiryItem::where('product_id', $row->id)->exists())) {
            return 'ক্রেতার এনকোয়ারি আছে, মুছলে সেগুলোও মুছে যাবে; বদলে নিষ্ক্রিয় করুন';
        }
        if ($list === 'combo-enquiries') {
            if ($row->quotes()->exists()) {
                return 'কোটেশন দেওয়া হয়েছে';
            }
            $row->delete();

            return null;
        }

        return $this->single(fn () => match ($list) {
            'products'        => app(ProductController::class)->destroy($row),
            'categories'      => app(CategoryController::class)->destroy($row),
            'combos'          => app(ComboController::class)->destroy($row),
            'faqs'            => app(FaqController::class)->destroy($row),
            'reviews'         => app(ReviewController::class)->destroy($row),
            'product-reviews' => app(ProductReviewController::class)->destroy($row),
            'hero-slides'     => app(HeroSlideController::class)->destroy($row),
            'delivery-zones'  => app(DeliveryZoneController::class)->destroy($row),
            'delivery-rates'  => app(DeliveryRateController::class)->destroy($row),
            'customers'       => app(CustomerController::class)->destroy($row),
            'enquiries'       => app(WholesaleEnquiryController::class)->destroy($row),
            'orders'          => app(OrderController::class)->destroy($request, $row),
            'orders-trash'    => app(OrderController::class)->forceDelete($row->id),
        });
    }

    /** Run the single-row controller action; its error message (if any) is the reason. */
    private function single(callable $action): ?string
    {
        $action();
        session()->forget('success');

        return session()->pull('error');
    }

    private function name(Model $row): string
    {
        return (string) ($row->order_number ?? $row->name_bn ?? $row->zone_name ?? $row->name ?? $row->customer_name ?? $row->title ?? '#'.$row->id);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\ElearningCourse;
use App\Models\ElearningOrder;
use App\Services\Elearning\ElearningPaymentService;
use App\Services\Elearning\ElearningProvisioner;
use App\Services\Elearning\MoodleClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Admin > Online courses: what is sold, and the orders (confirm, retry access, resend login).
 */
class ElearningAdminController extends Controller
{
    // ---------------------------------------------------------------- courses

    public function courses()
    {
        $courses = ElearningCourse::withCount([
            'orders as active_orders_count' => fn ($q) => $q->where('status', ElearningOrder::STATUS_ACTIVE),
        ])->orderBy('sort_order')->orderBy('title')->get();

        return view('ktvtc.admin.elearning.courses', [
            'courses' => $courses,
            'moodleReady' => app(MoodleClient::class)->isConfigured(),
        ]);
    }

    public function create()
    {
        return view('ktvtc.admin.elearning.course-form', ['course' => new ElearningCourse(['is_active' => true]), 'collegeCourses' => $this->collegeCourses()]);
    }

    public function edit(ElearningCourse $elearningCourse)
    {
        return view('ktvtc.admin.elearning.course-form', ['course' => $elearningCourse, 'collegeCourses' => $this->collegeCourses()]);
    }

    public function store(Request $request)
    {
        $course = ElearningCourse::create($this->validated($request));
        return redirect()->route('admin.elearning.courses')->with('success', "\"{$course->title}\" added.");
    }

    public function update(Request $request, ElearningCourse $elearningCourse)
    {
        $elearningCourse->update($this->validated($request, $elearningCourse));
        return redirect()->route('admin.elearning.courses')->with('success', "\"{$elearningCourse->title}\" saved.");
    }

    public function destroy(ElearningCourse $elearningCourse)
    {
        $elearningCourse->update(['is_active' => false]);
        $elearningCourse->delete(); // soft delete: past orders keep their course
        return redirect()->route('admin.elearning.courses')->with('success', 'Course removed from sale.');
    }

    /** "Check" button next to the Moodle course id. */
    public function checkMoodleCourse(Request $request, MoodleClient $moodle): JsonResponse
    {
        $request->validate(['moodle_course_id' => 'required|integer|min:2']);
        try {
            $course = $moodle->course((int) $request->input('moodle_course_id'));
            return $course
                ? response()->json(['success' => true, 'message' => 'Found: ' . $course['fullname'] . (empty($course['visible']) ? ' (hidden from students on the portal)' : '')])
                : response()->json(['success' => false, 'message' => 'No course with that id on the portal.']);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    private function validated(Request $request, ?ElearningCourse $existing = null): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'summary' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:20000',
            'price' => 'required|numeric|min:1|max:1000000',
            'moodle_course_id' => 'required|integer|min:2', // 1 is the Moodle front page
            'access_days' => 'nullable|integer|min:1|max:3650',
            'duration_text' => 'nullable|string|max:100',
            'course_id' => 'nullable|exists:courses,id',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'nullable|boolean',
            'cover' => 'nullable|image|max:3072',
        ]);

        if ($request->hasFile('cover')) {
            if ($existing?->cover_image && !str_starts_with($existing->cover_image, 'http')) {
                Storage::disk('public')->delete($existing->cover_image);
            }
            $data['cover_image'] = $request->file('cover')->store('elearning', 'public');
        }
        unset($data['cover']);
        $data['is_active'] = $request->boolean('is_active');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        return $data;
    }

    private function collegeCourses()
    {
        return Course::where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    // ---------------------------------------------------------------- orders

    public function orders(Request $request)
    {
        $orders = ElearningOrder::with(['elearningCourse' => fn ($q) => $q->withTrashed()])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . $request->input('q') . '%';
                $q->where(fn ($w) => $w->where('reference', 'like', $term)->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term)->orWhere('mpesa_receipt_number', 'like', $term)
                    ->orWhere('first_name', 'like', $term)->orWhere('last_name', 'like', $term));
            })
            ->latest('id')->paginate(25)->withQueryString();

        $counts = ElearningOrder::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $revenue = ElearningOrder::whereIn('status', [ElearningOrder::STATUS_CONFIRMED, ElearningOrder::STATUS_ACTIVE])->sum('amount');

        return view('ktvtc.admin.elearning.orders', compact('orders', 'counts', 'revenue'));
    }

    /**
     * The money is on the bank/M-Pesa statement but was not confirmed automatically:
     * staff confirm it with the receipt number, and access is set up straight away.
     */
    public function confirm(Request $request, ElearningOrder $order, ElearningPaymentService $payments)
    {
        $data = $request->validate(['receipt' => 'required|string|max:30|alpha_num']);
        $receipt = strtoupper($data['receipt']);

        $usedElsewhere = ElearningOrder::where('mpesa_receipt_number', $receipt)->whereKeyNot($order->id)
            ->whereIn('status', [ElearningOrder::STATUS_CONFIRMED, ElearningOrder::STATUS_ACTIVE])->value('reference');
        if ($usedElsewhere) {
            return back()->with('error', "Receipt {$receipt} was already used for order {$usedElsewhere}.");
        }

        $by = 'admin: ' . ($request->user()->name ?? $request->user()->email ?? $request->user()->id);
        if (!$payments->confirm($order, $by, $receipt)) {
            return back()->with('error', "Order {$order->reference} is already confirmed.");
        }

        $order->refresh();
        return back()->with($order->status === ElearningOrder::STATUS_ACTIVE ? 'success' : 'error',
            $order->status === ElearningOrder::STATUS_ACTIVE
                ? "Confirmed. {$order->full_name} is enrolled and their login details were sent."
                : "Confirmed, but portal access failed: {$order->provision_error}. It will retry automatically.");
    }

    public function retry(ElearningOrder $order, ElearningProvisioner $provisioner)
    {
        if ($order->status !== ElearningOrder::STATUS_CONFIRMED) {
            return back()->with('error', 'Only confirmed orders waiting for access can be retried.');
        }
        return $provisioner->provision($order)
            ? back()->with('success', "{$order->reference}: access set up and login details sent.")
            : back()->with('error', "{$order->reference}: still failing: " . $order->fresh()->provision_error);
    }

    public function resend(ElearningOrder $order, ElearningProvisioner $provisioner)
    {
        if ($order->status !== ElearningOrder::STATUS_ACTIVE) {
            return back()->with('error', 'Only active orders have login details to resend.');
        }
        $provisioner->sendLoginDetails($order, force: true);
        return back()->with('success', "Login instructions sent again to {$order->phone} and {$order->email}.");
    }
}

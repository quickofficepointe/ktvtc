@extends('layouts.app')

@section('title', 'Your online course order ' . $order->reference . ' - Kenswed Technical College')

@section('content')
@php
    $portal = config('elearning.moodle_url');
    $waiting = in_array($order->status, ['pending', 'paid', 'confirmed'], true);
@endphp
<section class="py-14 bg-gray-50 min-h-[60vh]">
    <div class="container mx-auto px-4 max-w-xl">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-8 text-center" aria-live="polite">

            @if($order->status === 'active')
                <div class="w-16 h-16 rounded-full bg-green-100 text-green-600 flex items-center justify-center mx-auto mb-4 text-2xl"><i class="fas fa-check"></i></div>
                <h1 class="text-2xl font-bold text-gray-900 mb-2">You're enrolled, {{ $order->first_name }}!</h1>
                <p class="text-gray-600 mb-6">
                    @if($order->moodle_account_created)
                        Your eLearning username and password were sent by SMS to {{ \Illuminate\Support\Str::mask($order->phone, '*', 3, -3) }} and to your email.
                        You'll set your own password when you first log in.
                    @else
                        <strong>{{ $course->title }}</strong> was added to your existing eLearning account. Log in with your usual username
                        (<strong>{{ $order->moodle_username }}</strong>). Forgot your password? Use "Lost password?" on the login page.
                    @endif
                </p>
                <a href="{{ $portal }}" target="_blank" rel="noopener" class="inline-block bg-[#B91C1C] hover:bg-[#991B1B] text-white font-semibold px-8 py-3 rounded-lg">Go to eLearning</a>
            @elseif($order->status === 'failed')
                <div class="w-16 h-16 rounded-full bg-red-100 text-red-600 flex items-center justify-center mx-auto mb-4 text-2xl"><i class="fas fa-times"></i></div>
                <h1 class="text-2xl font-bold text-gray-900 mb-2">Payment not completed</h1>
                <p class="text-gray-600 mb-6">{{ $status['message'] ?? 'The M-Pesa payment was cancelled or did not go through. You have not been charged.' }}</p>
                <a href="{{ route('elearning.show', $course) }}" class="inline-block bg-[#B91C1C] hover:bg-[#991B1B] text-white font-semibold px-8 py-3 rounded-lg">Try again</a>
            @elseif($order->status === 'pending')
                <div class="animate-spin rounded-full h-14 w-14 border-b-2 border-[#B91C1C] mx-auto mb-4"></div>
                <h1 class="text-2xl font-bold text-gray-900 mb-2">Waiting for your M-Pesa payment</h1>
                <p class="text-gray-600">If you received an M-Pesa message for KES {{ number_format($order->amount) }}, <strong>don't pay again</strong>: this page updates by itself.</p>
            @else
                <div class="animate-spin rounded-full h-14 w-14 border-b-2 border-green-600 mx-auto mb-4"></div>
                <h1 class="text-2xl font-bold text-gray-900 mb-2">Payment received</h1>
                <p class="text-gray-600">We're setting up your eLearning access. Your login details will arrive by SMS and email, usually within a few minutes. You can close this page.</p>
            @endif

            <dl class="mt-8 pt-6 border-t border-gray-100 text-sm text-left grid grid-cols-2 gap-y-2">
                <dt class="text-gray-500">Course</dt><dd class="font-medium text-gray-900 text-right">{{ $course->title }}</dd>
                <dt class="text-gray-500">Order</dt><dd class="font-medium text-gray-900 text-right">{{ $order->reference }}</dd>
                <dt class="text-gray-500">Amount</dt><dd class="font-medium text-gray-900 text-right">KES {{ number_format($order->amount, 2) }}</dd>
                @if($order->isPaid() && $order->mpesa_receipt_number)
                    <dt class="text-gray-500">M-Pesa receipt</dt><dd class="font-medium text-gray-900 text-right">{{ $order->mpesa_receipt_number }}</dd>
                @endif
                @if($order->access_until)
                    <dt class="text-gray-500">Access until</dt><dd class="font-medium text-gray-900 text-right">{{ $order->access_until->format('j M Y') }}</dd>
                @endif
            </dl>
            <p class="text-xs text-gray-500 mt-6">Need help? Quote order {{ $order->reference }} when you contact the college.</p>
        </div>
    </div>
</section>

@if($waiting)
<script>
// Refresh while the payment / access is in progress (stops after ~15 minutes)
(function () {
    let polls = 0;
    const timer = setInterval(function () {
        if (++polls > 180) { clearInterval(timer); return; }
        fetch('{{ route('elearning.status') }}', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}'},
            body: JSON.stringify({reference: '{{ $order->reference }}'})
        }).then(r => r.json()).then(d => {
            if (d.status && d.status !== '{{ $order->status }}') { window.location.reload(); }
        }).catch(() => {});
    }, 5000);
})();
</script>
@endif
@endsection

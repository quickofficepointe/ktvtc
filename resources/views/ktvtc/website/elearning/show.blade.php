@extends('layouts.app')

@section('title', $course->title . ' - Online Course - Kenswed Technical College')

@section('content')
<section class="bg-gradient-to-r from-[#B91C1C] to-[#BF1F30] py-12 text-white">
    <div class="container mx-auto px-4">
        <a href="{{ route('elearning.index') }}" class="text-sm opacity-80 hover:opacity-100"><i class="fas fa-arrow-left mr-1"></i> All online courses</a>
        <h1 class="text-3xl md:text-4xl font-bold mt-3 mb-3">{{ $course->title }}</h1>
        @if($course->summary)
            <p class="text-lg opacity-90 max-w-3xl">{{ $course->summary }}</p>
        @endif
        <div class="flex flex-wrap gap-x-6 gap-y-2 mt-5 text-sm opacity-90">
            <span><i class="fas fa-laptop mr-1"></i> Self-paced, online</span>
            @if($course->duration_text)<span><i class="far fa-clock mr-1"></i> {{ $course->duration_text }}</span>@endif
            <span><i class="fas fa-infinity mr-1"></i> {{ $course->accessLabel() }}</span>
        </div>
    </div>
</section>

<section class="py-12 bg-gray-50">
    <div class="container mx-auto px-4 grid grid-cols-1 lg:grid-cols-3 gap-8">

        {{-- About --}}
        <div class="lg:col-span-2 space-y-6">
            @if($course->coverUrl())
                <img src="{{ $course->coverUrl() }}" alt="" class="w-full rounded-xl border border-gray-200 aspect-video object-cover">
            @endif
            <div class="bg-white rounded-xl border border-gray-200 p-6 md:p-8">
                <h2 class="text-xl font-bold text-gray-900 mb-4">About this course</h2>
                <div class="text-gray-700 leading-relaxed">{!! nl2br(e($course->description ?: $course->summary)) !!}</div>
            </div>
            <div class="bg-white rounded-xl border border-gray-200 p-6 md:p-8">
                <h2 class="text-xl font-bold text-gray-900 mb-4">How it works</h2>
                <ol class="space-y-3 text-gray-700">
                    <li class="flex gap-3"><span class="flex-none w-7 h-7 rounded-full bg-red-50 text-[#B91C1C] font-bold flex items-center justify-center text-sm">1</span> Fill in your details and pay KES {{ number_format($course->price) }} by M-Pesa.</li>
                    <li class="flex gap-3"><span class="flex-none w-7 h-7 rounded-full bg-red-50 text-[#B91C1C] font-bold flex items-center justify-center text-sm">2</span> Within minutes you get your eLearning username and password by SMS and email.</li>
                    <li class="flex gap-3"><span class="flex-none w-7 h-7 rounded-full bg-red-50 text-[#B91C1C] font-bold flex items-center justify-center text-sm">3</span> Log in at {{ preg_replace('#^https?://#', '', config('elearning.moodle_url')) }} and start learning at your own pace.</li>
                </ol>
            </div>
        </div>

        {{-- Checkout --}}
        <aside>
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 lg:sticky lg:top-24">
                <div class="flex items-baseline justify-between mb-5">
                    <span class="text-gray-600">Price</span>
                    <span class="text-3xl font-bold text-gray-900">KES {{ number_format($course->price) }}</span>
                </div>

                <form id="checkoutForm" novalidate>
                    <div class="grid grid-cols-2 gap-3 mb-3">
                        <div>
                            <label for="first_name" class="block text-sm font-medium text-gray-700 mb-1">First name</label>
                            <input id="first_name" name="first_name" required maxlength="60" autocomplete="given-name" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-[#B91C1C] focus:border-transparent">
                        </div>
                        <div>
                            <label for="last_name" class="block text-sm font-medium text-gray-700 mb-1">Last name</label>
                            <input id="last_name" name="last_name" required maxlength="60" autocomplete="family-name" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-[#B91C1C] focus:border-transparent">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                        <input id="email" name="email" type="email" required maxlength="120" autocomplete="email" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-[#B91C1C] focus:border-transparent">
                        <p class="text-xs text-gray-500 mt-1">This becomes your eLearning username.</p>
                    </div>
                    <div class="mb-5">
                        <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">M-Pesa phone number</label>
                        <input id="phone" name="phone" type="tel" required maxlength="20" autocomplete="tel" placeholder="0712 345 678" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-[#B91C1C] focus:border-transparent">
                        <p class="text-xs text-gray-500 mt-1">The payment prompt and your login details go to this number.</p>
                    </div>
                    <p id="formError" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg p-3" role="alert"></p>
                    <button type="submit" id="payButton" class="w-full bg-[#B91C1C] hover:bg-[#991B1B] disabled:opacity-60 text-white font-semibold py-3.5 rounded-lg shadow-sm">
                        Pay KES {{ number_format($course->price) }} with M-Pesa
                    </button>
                </form>

                <div id="waiting" class="hidden text-center py-4" aria-live="polite">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-[#B91C1C] mx-auto mb-4"></div>
                    <h3 id="waitingTitle" class="text-lg font-semibold text-gray-900 mb-1">Check your phone</h3>
                    <p id="waitingText" class="text-sm text-gray-600">Enter your M-Pesa PIN to pay KES {{ number_format($course->price) }}. Keep this page open.</p>
                </div>

                <div id="failed" class="hidden text-center py-4" role="alert">
                    <div class="w-12 h-12 rounded-full bg-red-100 text-red-600 flex items-center justify-center mx-auto mb-3"><i class="fas fa-times"></i></div>
                    <h3 class="text-lg font-semibold text-gray-900 mb-1">Payment not completed</h3>
                    <p id="failedText" class="text-sm text-gray-600 mb-4"></p>
                    <button type="button" id="retryButton" class="w-full bg-[#B91C1C] hover:bg-[#991B1B] text-white font-semibold py-3 rounded-lg">Send the M-Pesa prompt again</button>
                </div>

                <p class="text-xs text-gray-500 mt-5 text-center"><i class="fas fa-lock mr-1"></i> Secure M-Pesa payment to Kenswed Technical College via KCB.</p>
            </div>
        </aside>
    </div>
</section>

<script>
(function () {
    const csrf = '{{ csrf_token() }}';
    const orderUrl = '{{ route('elearning.order', $course) }}';
    const statusUrl = '{{ route('elearning.status') }}';
    const payUrlTemplate = '{{ route('elearning.pay', ['reference' => '__REF__']) }}';
    const orderPageTemplate = '{{ route('elearning.order.show', ['reference' => '__REF__']) }}';
    const $ = (id) => document.getElementById(id);
    let reference = null, timer = null, polls = 0;

    function show(state) {
        ['checkoutForm', 'waiting', 'failed'].forEach(id => $(id).classList.toggle('hidden', id !== state));
    }
    function formError(msg) {
        $('formError').textContent = msg;
        $('formError').classList.toggle('hidden', !msg);
    }
    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify(body)
        }).then(async r => {
            const data = await r.json().catch(() => ({}));
            if (r.status === 422) {
                const first = data.errors ? Object.values(data.errors)[0][0] : 'Please check your details.';
                throw new Error(first);
            }
            if (r.status === 429) throw new Error('Too many attempts. Please wait a minute and try again.');
            return data;
        });
    }
    function startPolling() {
        polls = 0;
        clearInterval(timer);
        timer = setInterval(poll, 3000);
    }
    function poll() {
        polls++;
        post(statusUrl, {reference}).then(data => {
            if (data.active) {
                clearInterval(timer);
                window.location.href = orderPageTemplate.replace('__REF__', reference);
            } else if (data.paid) {
                $('waitingTitle').textContent = 'Payment received';
                $('waitingText').textContent = 'Setting up your eLearning access. This usually takes under a minute.';
                if (polls > 60) { clearInterval(timer); window.location.href = orderPageTemplate.replace('__REF__', reference); }
            } else if (data.status === 'failed') {
                clearInterval(timer);
                $('failedText').textContent = data.message || 'The payment was cancelled or did not go through.';
                show('failed');
            } else if (polls > 40) {
                clearInterval(timer);
                window.location.href = orderPageTemplate.replace('__REF__', reference);
            }
        }).catch(() => { /* network blip: keep polling */ });
    }

    $('checkoutForm').addEventListener('submit', function (e) {
        e.preventDefault();
        formError('');
        const body = Object.fromEntries(new FormData(this).entries());
        if (!body.first_name || !body.last_name || !body.email || !body.phone) {
            formError('Please fill in all fields.');
            return;
        }
        $('payButton').disabled = true;
        post(orderUrl, body).then(data => {
            if (!data.success) throw new Error(data.message || 'Could not start the payment.');
            reference = data.reference;
            show('waiting');
            startPolling();
        }).catch(err => {
            formError(err.message);
            $('payButton').disabled = false;
        });
    });

    $('retryButton').addEventListener('click', function () {
        this.disabled = true;
        post(payUrlTemplate.replace('__REF__', reference), {phone: $('phone').value}).then(data => {
            if (!data.success) throw new Error(data.message || 'Could not send the prompt.');
            $('waitingTitle').textContent = 'Check your phone';
            show('waiting');
            startPolling();
        }).catch(err => {
            $('failedText').textContent = err.message;
        }).finally(() => { this.disabled = false; });
    });
})();
</script>
@endsection

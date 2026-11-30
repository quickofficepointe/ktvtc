@extends('ktvtc.admin.layout.adminlayout')

@section('title', 'Online Course Orders')
@section('subtitle', 'Payments for online courses and their eLearning portal access')

@section('content')
@php
    $badge = [
        'pending' => 'bg-gray-100 text-gray-700',
        'paid' => 'bg-yellow-100 text-yellow-800',
        'confirmed' => 'bg-blue-100 text-blue-800',
        'active' => 'bg-green-100 text-green-800',
        'failed' => 'bg-red-100 text-red-700',
    ];
    $labels = ['' => 'All', 'paid' => 'Paid, not confirmed', 'confirmed' => 'Access pending', 'active' => 'Active', 'pending' => 'Waiting for payment', 'failed' => 'Failed'];
@endphp

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <p class="text-sm text-gray-600">Active learners</p>
        <p class="text-2xl font-bold text-gray-900 mt-1">{{ $counts['active'] ?? 0 }}</p>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 p-5">
        <p class="text-sm text-gray-600">Revenue (confirmed)</p>
        <p class="text-2xl font-bold text-gray-900 mt-1">KES {{ number_format($revenue) }}</p>
    </div>
    <div class="bg-white rounded-xl border {{ ($counts['paid'] ?? 0) ? 'border-yellow-300' : 'border-gray-200' }} p-5">
        <p class="text-sm text-gray-600">Paid, waiting for bank</p>
        <p class="text-2xl font-bold text-gray-900 mt-1">{{ $counts['paid'] ?? 0 }}</p>
    </div>
    <div class="bg-white rounded-xl border {{ ($counts['confirmed'] ?? 0) ? 'border-blue-300' : 'border-gray-200' }} p-5">
        <p class="text-sm text-gray-600">Access being set up</p>
        <p class="text-2xl font-bold text-gray-900 mt-1">{{ $counts['confirmed'] ?? 0 }}</p>
    </div>
</div>

<form method="GET" class="flex flex-wrap gap-3 mb-4">
    <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" onchange="this.form.submit()">
        @foreach($labels as $value => $text)
            <option value="{{ $value }}" @selected(request('status', '') === $value)>{{ $text }}</option>
        @endforeach
    </select>
    <input name="q" value="{{ request('q') }}" placeholder="Search name, email, phone, order or receipt" class="flex-1 min-w-[16rem] border border-gray-300 rounded-lg px-3 py-2 text-sm">
    <button class="px-4 py-2 bg-gray-800 text-white rounded-lg text-sm font-medium">Search</button>
</form>

<div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-gray-600 text-xs uppercase tracking-wide">
            <tr>
                <th class="text-left px-4 py-3">Order</th>
                <th class="text-left px-4 py-3">Learner</th>
                <th class="text-left px-4 py-3">Course</th>
                <th class="text-right px-4 py-3">Amount</th>
                <th class="text-left px-4 py-3">Status</th>
                <th class="text-left px-4 py-3">Action</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($orders as $order)
                <tr class="align-top">
                    <td class="px-4 py-3 whitespace-nowrap">
                        <div class="font-semibold text-gray-900">{{ $order->reference }}</div>
                        <div class="text-xs text-gray-500">{{ $order->created_at->format('d M Y H:i') }}</div>
                        @if($order->mpesa_receipt_number)<div class="text-xs text-gray-500">{{ $order->mpesa_receipt_number }}</div>@endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-900">{{ $order->full_name }}</div>
                        <div class="text-xs text-gray-500">{{ $order->email }} · {{ $order->phone }}</div>
                        @if($order->moodle_username)
                            <div class="text-xs text-gray-500">Portal: {{ $order->moodle_username }}{{ $order->moodle_account_created ? ' (new)' : ' (existing)' }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-gray-700">{{ $order->elearningCourse->title ?? '-' }}</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">KES {{ number_format($order->amount) }}</td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded-full text-xs font-medium {{ $badge[$order->status] ?? 'bg-gray-100' }}">{{ $order->statusLabel() }}</span>
                        @if($order->confirmed_by)<div class="text-xs text-gray-500 mt-1">Confirmed by {{ $order->confirmed_by }}</div>@endif
                        @if($order->access_until)<div class="text-xs text-gray-500">Until {{ $order->access_until->format('d M Y') }}</div>@endif
                        @if($order->provision_error && $order->status !== 'active')
                            <div class="text-xs text-red-700 mt-1 max-w-xs">{{ \Illuminate\Support\Str::limit($order->provision_error, 140) }}</div>
                        @endif
                        @if($order->status === 'active' && !$order->login_sent_at)
                            <div class="text-xs text-red-700 mt-1">Login details not delivered yet</div>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        @if(in_array($order->status, ['paid', 'pending', 'failed'], true))
                            <form method="POST" action="{{ route('admin.elearning.orders.confirm', $order) }}" class="flex gap-2"
                                  onsubmit="return confirm('Only confirm after seeing KES {{ number_format($order->amount) }} for this order on the M-Pesa / bank statement. Give access now?')">
                                @csrf
                                <input name="receipt" required maxlength="30" placeholder="M-Pesa receipt" value="{{ $order->mpesa_receipt_number }}"
                                       class="w-32 border border-gray-300 rounded-lg px-2 py-1.5 text-xs uppercase">
                                <button class="px-3 py-1.5 bg-primary text-white rounded-lg text-xs font-semibold whitespace-nowrap">Confirm</button>
                            </form>
                        @elseif($order->status === 'confirmed')
                            <form method="POST" action="{{ route('admin.elearning.orders.retry', $order) }}">
                                @csrf
                                <button class="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-semibold">Retry access</button>
                            </form>
                        @elseif($order->status === 'active')
                            <form method="POST" action="{{ route('admin.elearning.orders.resend', $order) }}">
                                @csrf
                                <button class="px-3 py-1.5 border border-gray-300 rounded-lg text-xs font-medium hover:bg-gray-50">Resend login</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">No orders found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $orders->links() }}</div>

<p class="text-xs text-gray-500 mt-6 max-w-3xl">
    Access is given automatically once KCB's payment notification (IPN) confirms the money arrived.
    "Paid, not confirmed" means M-Pesa told the buyer it was paid but the bank has not confirmed it yet:
    check the statement and confirm by hand if the money is there.
</p>
@endsection

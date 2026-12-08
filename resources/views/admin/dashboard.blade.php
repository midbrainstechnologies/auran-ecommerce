@extends('layouts.admin')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">OVERVIEW</div><h1>Good day, {{ explode(' ', auth('admin')->user()->name)[0] }}.</h1><p>Here’s what’s happening with your store today.</p></div>
        <div class="date-chip">{{ now()->format('D, d M Y') }}</div>
    </div>

    <div class="stats-grid">
        <article class="stat-card"><div class="stat-top"><span>Total orders</span><span class="stat-icon rose">▧</span></div><strong>{{ number_format($stats['orders']) }}</strong><small>All non-cancelled placed orders</small></article>
        <article class="stat-card"><div class="stat-top"><span>Pending orders</span><span class="stat-icon gold">◷</span></div><strong>{{ number_format($stats['pending_orders']) }}</strong><small>Awaiting admin acceptance</small></article>
        <article class="stat-card"><div class="stat-top"><span>Sales value</span><span class="stat-icon green">₹</span></div><strong>₹{{ number_format($stats['revenue'], 2) }}</strong><small>Based on placed order totals</small></article>
        <article class="stat-card"><div class="stat-top"><span>Customers</span><span class="stat-icon lilac">♙</span></div><strong>{{ number_format($stats['customers']) }}</strong><small>Active customer accounts</small></article>
        <article class="stat-card"><div class="stat-top"><span>Active products</span><span class="stat-icon blue">◇</span></div><strong>{{ number_format($stats['products']) }}</strong><small>Published catalogue products</small></article>
        <article class="stat-card"><div class="stat-top"><span>Low-stock variants</span><span class="stat-icon orange">!</span></div><strong>{{ number_format($stats['low_stock']) }}</strong><small>Active variants with 5 or fewer units</small></article>
    </div>

    <section class="panel">
        <div class="panel-header"><div><h2>Recent orders</h2><p>Latest orders received by your store</p></div><span class="panel-tag">LIVE DATABASE</span></div>
        <div class="table-wrap">
            <table class="admin-table">
                <thead><tr><th>ORDER</th><th>CUSTOMER</th><th>DATE</th><th>PAYMENT</th><th>AMOUNT</th><th>STATUS</th></tr></thead>
                <tbody>
                @forelse ($recentOrders as $order)
                    @php
                        $isCancelled = (string) $order->is_cancelled === '1';
                        $status = $isCancelled ? 'Cancelled' : ($statusLabels[(string) $order->status] ?? 'Unknown');
                        $statusClass = $isCancelled ? 'cancelled' : 'status-' . (string) $order->status;
                    @endphp
                    <tr>
                        <td><strong>#{{ $order->order_id ?: $order->id }}</strong><small class="muted-cell">ID {{ $order->id }}</small></td>
                        <td>{{ $order->customer_name ?: 'Customer #' . $order->user_id }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($order->date)->format('d M Y') }}</td>
                        <td>{{ strtoupper($order->paymode ?: '—') }}</td>
                        <td class="amount-cell">₹{{ number_format((float) $order->amt, 2) }}</td>
                        <td><span class="status-pill {{ $statusClass }}">{{ $status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty-state">No orders found yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <div class="dashboard-note"><strong>Next modules:</strong> Product catalogue, categories, inventory and order processing will be added to this same admin workspace. Your existing storefront and customer accounts remain separate.</div>
@endsection

@extends('layouts.admin')
@section('title','Product Reviews')
@section('heading','Product Reviews')
@section('content')
<style>
.review-stats{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:18px}.review-stat,.review-card{background:#fff;border:1px solid #eee7e2;border-radius:12px;padding:16px}.review-stat{min-width:130px}.review-stat small{display:block;color:#887e77}.review-stat strong{font-size:22px}.review-toolbar{display:flex;gap:8px;flex-wrap:wrap;margin:14px 0}.review-toolbar input,.review-toolbar select{padding:10px;border:1px solid #e5ddd7;border-radius:8px}.review-list{display:grid;gap:12px}.review-card-head{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.review-stars{color:#b88742;letter-spacing:2px}.review-body{white-space:pre-wrap;line-height:1.6;color:#514943}.review-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.review-actions form{display:inline}.review-actions button{border:1px solid #e6ddd6;background:#fff;border-radius:7px;padding:8px 11px;cursor:pointer}.review-actions button.primary{background:#2f2925;color:#fff}.review-actions button.danger{color:#a33d32}
</style>
<div class="review-stats">
    <div class="review-stat"><small>Total reviews</small><strong>{{ $counts->total ?? 0 }}</strong></div>
    <div class="review-stat"><small>Awaiting approval</small><strong>{{ $counts->pending ?? 0 }}</strong></div>
    <div class="review-stat"><small>Published</small><strong>{{ $counts->approved ?? 0 }}</strong></div>
</div>
<form class="review-toolbar" method="GET">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Search product, customer or review">
    <select name="status">
        <option value="">All statuses</option>
        @foreach(['pending'=>'Pending','approved'=>'Approved','rejected'=>'Rejected','hidden'=>'Hidden'] as $key=>$label)
            <option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>
        @endforeach
    </select>
    <button class="btn btn-primary">Filter</button>
</form>
<div class="review-list">
@forelse($reviews as $review)
    <article class="review-card">
        <div class="review-card-head">
            <div><strong>{{ $review->product_name }}</strong><div>{{ $review->customer_name ?: 'Customer' }} · {{ $review->customer_email }}</div><small>Order #{{ $review->order_table_id }} · {{ $review->created_at }}</small></div>
            <div><div class="review-stars">{{ str_repeat('★',(int)$review->rating) }}{{ str_repeat('☆',5-(int)$review->rating) }}</div><span class="status-pill">{{ ucfirst($review->status) }}</span></div>
        </div>
        @if($review->title)<h3>{{ $review->title }}</h3>@endif
        <p class="review-body">{{ $review->review }}</p>
        @php($attachments = DB::connection('mysql')->table('product_review_media')->where('review_id', $review->id)->orderBy('id')->get())
        @if($attachments->isNotEmpty())
            <div style="display:flex;gap:12px;flex-wrap:wrap;margin:12px 0">
                @foreach($attachments as $attachment)
                    <div style="border:1px solid #eee;border-radius:9px;padding:8px;max-width:220px">
                        @if($attachment->media_type === 'image')
                            <a href="{{ asset($attachment->file_path) }}" target="_blank" rel="noopener"><img src="{{ asset($attachment->file_path) }}" alt="Customer review attachment" style="width:190px;height:140px;object-fit:cover;border-radius:6px"></a>
                        @else
                            <video controls preload="metadata" style="width:190px;max-height:140px"><source src="{{ asset($attachment->file_path) }}" type="{{ $attachment->mime_type }}"></video>
                        @endif
                        <small style="display:block;margin:6px 0">Attachment · {{ ucfirst($attachment->status) }} · {{ number_format($attachment->file_size/1048576,1) }} MB</small>
                        @foreach(['approved'=>'Approve media','rejected'=>'Reject media','pending'=>'Set pending'] as $mediaStatus=>$mediaLabel)
                            <form method="POST" action="{{ route('admin.reviews.media.update',$attachment->id) }}" style="display:inline">@csrf @method('PATCH')
                                <input type="hidden" name="status" value="{{ $mediaStatus }}"><button>{{ $mediaLabel }}</button>
                            </form>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif
        <div class="review-actions">
            @foreach(['approved'=>'Approve','rejected'=>'Reject','hidden'=>'Hide','pending'=>'Set pending'] as $status=>$label)
                <form method="POST" action="{{ route('admin.reviews.update',$review->id) }}">@csrf @method('PATCH')
                    <input type="hidden" name="status" value="{{ $status }}">
                    <button class="{{ $status==='approved'?'primary':'' }}">{{ $label }}</button>
                </form>
            @endforeach
            <form method="POST" action="{{ route('admin.reviews.destroy',$review->id) }}" onsubmit="return confirm('Delete this review permanently?')">@csrf @method('DELETE')<button class="danger">Delete</button></form>
        </div>
    </article>
@empty
    <div class="review-card">No reviews found.</div>
@endforelse
</div>
{{ $reviews->links() }}
@endsection

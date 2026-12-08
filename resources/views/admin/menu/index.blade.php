@extends('layouts.admin')
@section('title', 'Menu Management')
@section('heading', 'Storefront Menu Management')
@push('styles')
    <style>
        .menu-admin {
            display: grid;
            gap: 18px;
            color: #342d32
        }

        .menu-admin .page-header {
            margin: 0 0 2px;
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px
        }

        .menu-admin .page-header h1 {
            font: 600 28px 'Playfair Display', serif;
            color: #30272c;
            margin: 4px 0
        }

        .menu-admin .page-header p {
            color: #80757b;
            margin: 0;
            font-size: 13px;
            line-height: 1.6
        }

        .menu-admin .admin-card {
            background: #fff;
            border: 1px solid #eee7eb;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 5px 20px #34202a08;
            padding: 20px !important;
            margin: 0 0 18px !important
        }

        .menu-admin .admin-card h2 {
            font: 600 17px 'DM Sans', sans-serif;
            color: #30272c;
            margin: 0 0 7px
        }

        .menu-admin .admin-card p {
            color: #897f85;
            font-size: 12px;
            line-height: 1.6;
            margin: 0 0 14px
        }

        .menu-admin .admin-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 760px
        }

        .menu-admin .admin-table thead th {
            text-align: left;
            padding: 12px 15px;
            background: #fbf9fa;
            color: #82767d;
            font-size: 10px;
            letter-spacing: .07em;
            text-transform: uppercase;
            border-bottom: 1px solid #f0eaee
        }

        .menu-admin .admin-table td {
            min-width: 110px;
        }
        .menu-admin .admin-table td:first-child { min-width: 180px; }
        .menu-admin .admin-table td {
            min-width: 110px;
        }
        .menu-admin .admin-table td:first-child { min-width: 180px; }
        .menu-admin .admin-table td {
            min-width: 110px;
        }
        .menu-admin .admin-table td:first-child { min-width: 180px; }
        .menu-admin .admin-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #f1ecef;
            font-size: 13px;
            color: #40383d;
            vertical-align: middle
        }

        .menu-admin .admin-table tbody tr:last-child td {
            border-bottom: 0
        }

        .menu-admin .admin-table tbody tr:hover {
            background: #fdfbfc
        }

        .menu-admin input[type=number],
        .menu-admin select {
            width: 100%;
            max-width: 170px;
            min-height: 40px;
            border: 1px solid #e6dfe3;
            border-radius: 9px;
            background: #fff;
            padding: 8px 11px;
            color: #332b30;
            font: inherit;
            font-size: 13px;
            outline: none;
            transition: border-color .15s, box-shadow .15s
        }

        .menu-admin select {
            appearance: none; -webkit-appearance: none; cursor: pointer; padding-right: 34px !important;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%237b6871' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 11px center; background-size: 14px;
            box-shadow: 0 1px 2px #2b182008;
        }
        .menu-admin select:hover { border-color:#cbb8c0; background-color:#fdfbfc; }
        .menu-admin select {
            appearance: none; -webkit-appearance: none; cursor: pointer; padding-right: 34px !important;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%237b6871' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 11px center; background-size: 14px;
            box-shadow: 0 1px 2px #2b182008;
        }
        .menu-admin select:hover { border-color:#cbb8c0; background-color:#fdfbfc; }
        .menu-admin input:focus,
        .menu-admin select:focus {
            border-color: #a77b8d;
            box-shadow: 0 0 0 3px #a77b8d20
        }

        .menu-admin .btn.btn-primary {
            border: 0;
            border-radius: 10px;
            background: #292326;
            color: #fff;
            padding: 12px 19px;
            font: 600 13px 'DM Sans', sans-serif;
            cursor: pointer;
            transition: background .15s, transform .15s;
            min-height: 42px
        }

        .menu-admin .btn.btn-primary:hover {
            background: #7b3f55;
            transform: translateY(-1px)
        }

        .menu-admin .admin-card>div[style*="overflow-x:auto"] {
            border: 1px solid #f0eaee;
            border-radius: 11px
        }

        @media(max-width:700px) {
            .menu-admin .page-header {
                align-items: flex-start;
                flex-direction: column
            }

            .menu-admin .admin-card {
                padding: 14px !important
            }
        }
    </style>
@endpush
@section('content')
    <div class="menu-admin">
        <div class="page-header">
            <div>
                <h1>Menu Management</h1>
                <p>Control navigation visibility, ordering and mega menus. Changes do not alter catalogue category ordering.
                </p>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.menu.update') }}">
            @csrf
            <div class="admin-card" style="padding:20px;margin-bottom:18px">
                <h2>Main navigation</h2>
                <p>These items appear across the top navigation. Enable the mega menu and choose its layout independently
                    for each main category. Auto is recommended; fixed layouts control the number of columns.</p>
                <div style="overflow-x:auto">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Main category</th>
                                <th>Show in menu</th>
                                <th>Order</th>
                                <th>Mega menu</th>
                                <th>Dropdown layout</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($categories as $item)
                                @php($s = $settings->get('category:' . $item->id))
                                <tr>
                                    <td><strong>{{ $item->name }}</strong></td>
                                    <td><select name="items[cat{{ $item->id }}][visible]">
                                            <option value="1" @selected(($s->is_visible ?? ($item->show_in_menu ?? 0)) == 1)>Visible</option>
                                            <option value="0" @selected(($s->is_visible ?? ($item->show_in_menu ?? 0)) == 0)>Hidden</option>
                                        </select></td>
                                    <td><input type="number" min="0" max="9999"
                                            name="items[cat{{ $item->id }}][sort_order]"
                                            value="{{ $s->sort_order ?? ($item->seq_no ?? 0) }}" style="width:90px"></td>
                                    <td><select name="items[cat{{ $item->id }}][mega_enabled]">
                                            <option value="1" @selected(($s->mega_enabled ?? 0) == 1)>Enabled</option>
                                            <option value="0" @selected(($s->mega_enabled ?? 0) == 0)>Disabled</option>
                                        </select></td>
                                    <td><select name="items[cat{{ $item->id }}][mega_layout]">
                                            <option value="auto" @selected(($s->mega_layout ?? 'auto') === 'auto')>Auto (recommended)</option>
                                            <option value="1x1" @selected(($s->mega_layout ?? 'auto') === '1x1')>1 × 1 — One column</option>
                                            <option value="2x2" @selected(($s->mega_layout ?? 'auto') === '2x2')>2 × 2 — Two columns</option>
                                            <option value="3x2" @selected(($s->mega_layout ?? 'auto') === '3x2')>3 × 2 — Three columns
                                            </option>
                                            <option value="3x3" @selected(($s->mega_layout ?? 'auto') === '3x3')>3 × 3 — Three columns
                                            </option>
                                            <option value="4x2" @selected(($s->mega_layout ?? 'auto') === '4x2')>4 × 2 — Four columns
                                            </option>
                                        </select></td>
                                </tr>
                                <input type="hidden" name="items[cat{{ $item->id }}][type]" value="category"><input
                                    type="hidden" name="items[cat{{ $item->id }}][id]" value="{{ $item->id }}">
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="admin-card" style="padding:20px;margin-bottom:18px">
                <h2>Subcategories</h2>
                <div style="overflow-x:auto">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Subcategory</th>
                                <th>Main category</th>
                                <th>Show</th>
                                <th>Order</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($subcategories as $item)
                                @php($s = $settings->get('subcategory:' . $item->id))
                                <tr>
                                    <td>{{ $item->name }}</td>
                                    <td>{{ $item->parent_name }}</td>
                                    <td><select name="items[sub{{ $item->id }}][visible]">
                                            <option value="1" @selected(($s->is_visible ?? 1) == 1)>Visible</option>
                                            <option value="0" @selected(($s->is_visible ?? 1) == 0)>Hidden</option>
                                        </select></td>
                                    <td><input type="number" min="0" max="9999"
                                            name="items[sub{{ $item->id }}][sort_order]"
                                            value="{{ $s->sort_order ?? 0 }}" style="width:90px"></td>
                                </tr>
                                <input type="hidden" name="items[sub{{ $item->id }}][type]" value="subcategory"><input
                                    type="hidden" name="items[sub{{ $item->id }}][id]" value="{{ $item->id }}">
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="admin-card" style="padding:20px;margin-bottom:18px">
                <h2>Child categories</h2>
                <div style="overflow-x:auto">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Child category</th>
                                <th>Subcategory</th>
                                <th>Show</th>
                                <th>Order</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($children as $item)
                                @php($s = $settings->get('child:' . $item->id))
                                <tr>
                                    <td>{{ $item->name }}</td>
                                    <td>{{ $item->subcategory_name }}</td>
                                    <td><select name="items[child{{ $item->id }}][visible]">
                                            <option value="1" @selected(($s->is_visible ?? 1) == 1)>Visible</option>
                                            <option value="0" @selected(($s->is_visible ?? 1) == 0)>Hidden</option>
                                        </select></td>
                                    <td><input type="number" min="0" max="9999"
                                            name="items[child{{ $item->id }}][sort_order]"
                                            value="{{ $s->sort_order ?? 0 }}" style="width:90px"></td>
                                </tr>
                                <input type="hidden" name="items[child{{ $item->id }}][type]" value="child"><input
                                    type="hidden" name="items[child{{ $item->id }}][id]" value="{{ $item->id }}">
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card" style="padding:20px;margin-bottom:18px">
                <h2>Curated collection links</h2>
                <p>These links replace the previous hardcoded Best Sellers, New Arrivals, Gifting and Wedding Edit
                    navigation items. Enable only the links you want customers to see.</p>
                <div style="overflow-x:auto">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Menu label</th>
                                <th>Show</th>
                                <th>Order</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ([1 => 'Best Sellers', 2 => 'New Arrivals', 3 => 'Gifting', 4 => 'Wedding Edit'] as $id => $label)
                                @php($s = $settings->get('collection:' . $id))
                                <tr>
                                    <td><strong>{{ $label }}</strong></td>
                                    <td><select name="items[collection{{ $id }}][visible]">
                                            <option value="1" @selected(($s->is_visible ?? 1) == 1)>Visible</option>
                                            <option value="0" @selected(($s->is_visible ?? 1) == 0)>Hidden</option>
                                        </select></td>
                                    <td><input type="number" min="0" max="9999"
                                            name="items[collection{{ $id }}][sort_order]"
                                            value="{{ $s->sort_order ?? 900 + $id }}" style="width:90px"></td>
                                </tr>
                                <input type="hidden" name="items[collection{{ $id }}][type]"
                                    value="collection"><input type="hidden"
                                    name="items[collection{{ $id }}][id]" value="{{ $id }}">
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <button class="btn btn-primary" type="submit">Save Menu Settings</button>
        </form>
    </div>
@endsection

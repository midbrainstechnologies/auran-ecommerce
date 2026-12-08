import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import axios from 'axios';

let wishlistSnapshot = null;
let wishlistSnapshotPromise = null;

const getWishlistSnapshot = () => {
    if (wishlistSnapshot) return Promise.resolve(wishlistSnapshot);
    if (!wishlistSnapshotPromise) {
        wishlistSnapshotPromise = axios.get('/react-api/wishlist', {
            headers: { Accept: 'application/json' },
        }).then(({ data }) => {
            wishlistSnapshot = Array.isArray(data.items) ? data.items : [];
            return wishlistSnapshot;
        }).catch(() => {
            wishlistSnapshot = [];
            return wishlistSnapshot;
        }).finally(() => { wishlistSnapshotPromise = null; });
    }
    return wishlistSnapshotPromise;
};

export const money = value => value === null || value === undefined
    ? '' : new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(value);

const SWATCH = { gold: '#d4b062', 'rose gold': '#d9a59a', rose: '#d9a59a', silver: '#cfd2d6' };

export default function ProductCard({ product }) {
    const [saved, setSaved] = useState(false);
    const [saving, setSaving] = useState(false);
    useEffect(() => {
        let active = true;
        getWishlistSnapshot().then(items => {
            if (active) setSaved(items.some(item => Number(item.product_id) === Number(product.id)));
        });
        const onWishlistChanged = event => {
            const detail = event.detail || {};
            if (Array.isArray(detail.items)) {
                wishlistSnapshot = detail.items;
                setSaved(detail.items.some(item => Number(item.product_id) === Number(product.id)));
            } else if (Number(detail.product_id) === Number(product.id)) {
                setSaved(detail.saved !== false);
                wishlistSnapshot = null;
                wishlistSnapshotPromise = null;
            } else if (detail.reset) {
                wishlistSnapshot = null;
                wishlistSnapshotPromise = null;
                getWishlistSnapshot().then(items => setSaved(items.some(item => Number(item.product_id) === Number(product.id))));
            }
        };
        window.addEventListener('auran-wishlist-changed', onWishlistChanged);
        return () => {
            active = false;
            window.removeEventListener('auran-wishlist-changed', onWishlistChanged);
        };
    }, [product.id]);
    const [wishMessage, setWishMessage] = useState('');
    const hover = product.images?.[1];
    const discount = product.has_discount && product.mrp > product.price
        ? Math.round((1 - product.price / product.mrp) * 100) : 0;
    const on = v => v === true || v === 1 || v === '1' || v === 'true';
    // Every flag that is set gets its own ribbon (stacked), plus any custom badge text.
    const badges = [
        product.badge ? { label: product.badge, tone: 'custom' } : null,
        on(product.is_bestseller) ? { label: 'Bestseller', tone: 'bestseller' } : null,
        on(product.is_new) ? { label: 'New Arrival', tone: 'new' } : null,
        on(product.is_featured) ? { label: 'Featured', tone: 'featured' } : null,
    ].filter(Boolean);
    const [added, setAdded] = useState(false);
    const [adding, setAdding] = useState(false);

    const quickAdd = async () => {
        if (adding) return;
        setAdding(true);
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const { data } = await axios.post('/react-api/cart/items', {
                product_id: product.id,
                ...(product.quick_add_variant_id ? { variant_id: product.quick_add_variant_id } : {}),
                quantity: 1,
            }, { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            window.dispatchEvent(new CustomEvent('auran-cart-changed', { detail: data }));
            setAdded(true);
            setTimeout(() => setAdded(false), 1800);
        } catch {
            window.location.assign(product.url);
        } finally { setAdding(false); }
    };

    const saveToWishlist = async () => {
        if (saving || saved) return;
        setSaving(true);
        setWishMessage('');
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const { data } = await axios.post('/react-api/wishlist', {
                product_id: product.id, stock_id: 0,
            }, { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            setSaved(true);
            setWishMessage(data.message || 'Saved to wishlist');
            wishlistSnapshot = null;
            wishlistSnapshotPromise = null;
            window.dispatchEvent(new CustomEvent('auran-wishlist-changed', {
                detail: { product_id: Number(product.id), saved: true },
            }));
        } catch (error) {
            setWishMessage(error.response?.data?.message || 'Could not save this item. Please try again.');
        } finally {
            setSaving(false);
        }
    };

    return <article className="pm-card">
        <Link className="pm-card-media" to={product.url} aria-label={`View ${product.name}`}>
            {product.image
                ? <img className="pm-img-main" src={product.image} alt={product.name} loading="lazy" onError={e => { e.currentTarget.style.display = 'none'; }} />
                : <div className="pm-card-placeholder"><span>auran</span></div>}
            {hover && <img className="pm-img-hover" src={hover} alt="" loading="lazy" />}
            {badges.length > 0 && <div className="pm-badges">{badges.map(b => <span key={b.label} className={`pm-badge is-${b.tone}`}>{b.label}</span>)}</div>}
            {Number(product.rating) > 0 && <span className="pm-rating"><b>{Number(product.rating).toFixed(1)}</b> <em>★</em>{product.reviews_count ? <i>|{product.reviews_count}</i> : null}</span>}
        </Link>
        <button type="button" className={`pm-wish${saved ? ' is-saved' : ''}`} aria-label={saved ? 'Saved to wishlist' : 'Add to wishlist'} aria-pressed={saved} disabled={saving} onClick={saveToWishlist}>{saved ? '♥' : '♡'}</button>
        {wishMessage && <span className="pm-wish-feedback" role="status">{wishMessage}</span>}
        <div className="pm-card-body">
            <div className="pm-price-row">
                <div className="pm-price">
                    <strong>{money(product.price)}</strong>
                    {discount > 0 && <del>{money(product.mrp)}</del>}
                    {discount > 0 && <span>{discount}% off</span>}
                </div>
                {product.quick_add
                    ? <button type="button" className={`pm-add${added ? ' is-added' : ''}`} disabled={adding} onClick={quickAdd} aria-label={`Add ${product.name} to cart`}>{added ? '✓' : adding ? '…' : '+'}</button>
                    : <Link className="pm-add" to={product.url} aria-label={`Choose options for ${product.name}`}>+</Link>}
            </div>
            {product.offer_text && <div className="pm-offer-line"><b>{product.offer_text}</b>{product.offer_more ? <span> + {product.offer_more} more</span> : null}</div>}
            {product.colors?.length > 0 && <div className="pm-swatches">
                {product.colors.map(c => <i key={c} title={c} style={{ background: SWATCH[String(c).toLowerCase()] || '#ddd' }} />)}
            </div>}
            <h3><Link to={product.url}>{product.name}</Link></h3>
        </div>
    </article>;
}

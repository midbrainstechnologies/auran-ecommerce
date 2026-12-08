import React, { useCallback, useEffect, useMemo, useState } from 'react';
import axios from 'axios';

const money = value => new Intl.NumberFormat('en-IN', {
    style: 'currency', currency: 'INR', minimumFractionDigits: 0, maximumFractionDigits: 2,
}).format(Number(value || 0));

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

export default function CartPage() {
    const [cart, setCart] = useState(null);
    const [loading, setLoading] = useState(true);
    const [busyKey, setBusyKey] = useState(null);
    const [drafts, setDrafts] = useState({});
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [itemErrors, setItemErrors] = useState({});
    const [recommendations, setRecommendations] = useState([]);
    const [addingProduct, setAddingProduct] = useState(null);
    const [summary, setSummary] = useState(null);
    const [offers, setOffers] = useState([]);
    const [offerBusy, setOfferBusy] = useState('');
    const [offerError, setOfferError] = useState('');
    const [showAllOffers, setShowAllOffers] = useState(false);
    const [codeOpen, setCodeOpen] = useState(false);
    const [codeInput, setCodeInput] = useState('');

    const loadCart = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const { data } = await axios.get('/react-api/cart', { headers: { Accept: 'application/json' } });
            setCart(data);
            setDrafts(Object.fromEntries((data.items || []).map(item => [item.key, String(item.quantity)])));
        } catch {
            setError('We could not load your bag. Please refresh the page.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { loadCart(); }, [loadCart]);

    useEffect(() => {
        let active = true;
        axios.get('/react-api/products?sort=featured&page=1', { headers: { Accept: 'application/json' } })
            .then(({ data }) => { if (active) setRecommendations(data.products || []); })
            .catch(() => {});
        return () => { active = false; };
    }, []);

    const loadSummary = useCallback(() => axios.get('/react-api/checkout/summary', { headers: { Accept: 'application/json' } })
        .then(({ data }) => setSummary(data)).catch(() => setSummary(null)), []);

    // Available offers: GET /react-api/coupons -> { coupons: [{ code, description, type, value, min_order_amount, max_discount, free_shipping }] }
    useEffect(() => {
        axios.get('/react-api/coupons', { headers: { Accept: 'application/json' } })
            .then(({ data }) => setOffers(data.coupons || [])).catch(() => setOffers([]));
    }, []);
    useEffect(() => { if (cart?.items?.length) loadSummary(); }, [cart?.subtotal, cart?.items?.length, loadSummary]);

    const appliedCode = summary?.coupon?.code || '';
    const appliedDiscount = Number(summary?.coupon?.discount || summary?.discount || 0);
    const subtotalNow = Number(cart?.subtotal || 0);
    const estimate = offer => {
        if (subtotalNow < Number(offer.min_order_amount || 0)) return 0;
        let v = offer.type === 'percentage' ? subtotalNow * Number(offer.value) / 100 : Number(offer.value);
        if (offer.max_discount) v = Math.min(v, Number(offer.max_discount));
        return Math.min(Math.round(v), subtotalNow);
    };
    const offerList = useMemo(() => offers.map(o => ({ ...o, saving: estimate(o), eligible: subtotalNow >= Number(o.min_order_amount || 0) }))
        .sort((a, b) => (a.code === appliedCode ? -1 : b.code === appliedCode ? 1 : b.saving - a.saving)), [offers, subtotalNow, appliedCode]);

    const applyOffer = async code => {
        code = String(code || '').trim().toUpperCase();
        if (!code) return;
        setOfferBusy(code); setOfferError(''); setMessage('');
        const previous = appliedCode;
        try {
            if (previous && previous !== code) await axios.delete('/react-api/checkout/coupon', { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            const { data } = await axios.post('/react-api/checkout/coupon/apply', { code }, { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            await loadSummary();
            setMessage(data.message || `${code} applied.`); setCodeInput(''); setCodeOpen(false);
        } catch (err) {
            const errors = err.response?.data?.errors;
            setOfferError(errors ? Object.values(errors).flat().join(' ') : (err.response?.data?.message || 'Could not apply this coupon.'));
            if (previous && previous !== code) {
                try { await axios.post('/react-api/checkout/coupon/apply', { code: previous }, { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } }); } catch {}
                await loadSummary();
            }
        } finally { setOfferBusy(''); }
    };
    const removeOffer = async () => {
        setOfferBusy(appliedCode); setOfferError('');
        try { await axios.delete('/react-api/checkout/coupon', { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } }); await loadSummary(); setMessage('Coupon removed.'); }
        catch (err) { setOfferError(err.response?.data?.message || 'Could not remove coupon.'); }
        finally { setOfferBusy(''); }
    };

    const updateRecoveryConsent = async enabled => {
        try {
            const { data } = await axios.post('/react-api/cart/recovery-consent', { enabled }, {
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            });
            setCart(current => current ? { ...current, recovery_consent: data.enabled } : current);
            setMessage(data.message);
        } catch (err) {
            setError(err.response?.data?.message || 'Could not update cart reminder preference.');
        }
    };

    const cartProductIds = useMemo(() => new Set((cart?.items || []).map(item => item.product_id)), [cart]);
    const suggestedProducts = useMemo(
        () => recommendations.filter(product => !cartProductIds.has(product.id) && product.stock > 0).slice(0, 4),
        [recommendations, cartProductIds]
    );

    const updateQuantity = async (item, value) => {
        const quantity = Math.max(1, Math.min(10, Number(value) || 1));
        if (quantity === item.quantity) {
            setDrafts(current => ({ ...current, [item.key]: String(item.quantity) }));
            return;
        }
        setBusyKey(item.key);
        setError('');
        setMessage('');
        setItemErrors(current => ({ ...current, [item.key]: '' }));
        try {
            const { data } = await axios.patch(`/react-api/cart/items/${encodeURIComponent(item.key)}`, { quantity }, {
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            });
            setCart(data);
            window.dispatchEvent(new CustomEvent('auran-cart-changed', { detail: data }));
            setDrafts(Object.fromEntries((data.items || []).map(row => [row.key, String(row.quantity)])));
            setMessage('Your bag has been updated.');
        } catch (err) {
            const stockMessage = err.response?.data?.message || 'We could not update this quantity. Please try again.';
            setError(stockMessage);
            setItemErrors(current => ({ ...current, [item.key]: stockMessage }));
            await loadCart();
        } finally {
            setBusyKey(null);
        }
    };

    const removeItem = async item => {
        setBusyKey(item.key);
        setError('');
        setMessage('');
        try {
            const { data } = await axios.delete(`/react-api/cart/items/${encodeURIComponent(item.key)}`, {
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            });
            setCart(data);
            window.dispatchEvent(new CustomEvent('auran-cart-changed', { detail: data }));
            setDrafts(Object.fromEntries((data.items || []).map(row => [row.key, String(row.quantity)])));
            setMessage('Item removed from your bag.');
        } catch (err) {
            setError(err.response?.data?.message || 'We could not remove this item. Please try again.');
        } finally {
            setBusyKey(null);
        }
    };

    const addRecommendation = async product => {
        setAddingProduct(product.id);
        setError('');
        setMessage('');
        try {
            const { data } = await axios.post('/react-api/cart/items', {
                product_id: product.id,
                ...(product.quick_add && product.quick_add_variant_id ? { variant_id: product.quick_add_variant_id } : {}),
                quantity: 1,
            }, { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            setCart(data);
            setDrafts(Object.fromEntries((data.items || []).map(row => [row.key, String(row.quantity)])));
            window.dispatchEvent(new CustomEvent('auran-cart-changed', { detail: data }));
            setMessage(`${product.name} added to your bag.`);
        } catch (err) {
            setError(err.response?.data?.message || 'Please open the product page to choose an available option.');
        } finally {
            setAddingProduct(null);
        }
    };

    const change = (item, delta) => {
        const next = item.quantity + delta;
        if (next >= 1 && next <= 10) updateQuantity(item, next);
    };

    const totalSavings = (cart?.items || []).reduce((n, i) => n + (i.mrp > i.unit_price ? (i.mrp - i.unit_price) * i.quantity : 0), 0) + appliedDiscount;
    const itemCount = cart?.item_count ?? (cart?.items || []).reduce((sum, item) => sum + item.quantity, 0);

    return <main className="rn-cart-main pm-cart-main">
        <div className="pm-cart-topline">
            <a href="/shop" aria-label="Continue shopping">←</a>
            <span>Cart <small>({itemCount} {itemCount === 1 ? 'Item' : 'Items'})</small></span>
        </div>

        {message && <div className="rn-cart-alert rn-cart-success" role="status">{message}</div>}
        {error && <div className="rn-cart-alert rn-cart-error" role="alert">{error}</div>}
        {loading && <div className="rn-loading">Loading your cart…</div>}

        {!loading && cart && cart.items.length > 0 && <div className="pm-cart-layout">
            <section className="pm-cart-left">
                <h1 className="pm-cart-section-title">Order Summary</h1>
                <div className="pm-cart-items">
                    {cart.items.map(item => {
                        const busy = busyKey === item.key;
                        const lineMrp = item.mrp > item.unit_price ? item.mrp * item.quantity : 0;
                        return <article className="pm-cart-item" key={item.key}>
                            <a className="pm-cart-image" href={item.url}>
                                {item.image ? <img src={item.image} alt={item.name} /> : <span>AURAN</span>}
                            </a>
                            <div className="pm-cart-item-info">
                                <h2><a href={item.url}>{item.name}</a></h2>
                                {item.variant_label && <p className="pm-cart-variant">{item.variant_label}</p>}
                                <div className="pm-cart-price"><strong>{money(item.line_total)}</strong>{lineMrp > 0 && <del>{money(lineMrp)}</del>}</div>
                                {item.quantity > 1 && <p className="pm-cart-unit">{item.quantity} × {money(item.unit_price)}</p>}
                                {!item.available && <p className="pm-cart-item-error">Stock has changed. Please reduce the quantity or remove this item.</p>}
                            </div>
                            <button className="pm-cart-trash" type="button" disabled={busy} onClick={() => removeItem(item)} aria-label={`Remove ${item.name}`}>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12h10l1-12M9 7V4h6v3" /></svg>
                            </button>
                            <div className={`pm-cart-item-actions ${busy ? 'is-busy' : ''}`}>
                                <button type="button" disabled={busy || item.quantity <= 1} onClick={() => change(item, -1)} aria-label={`Decrease ${item.name} quantity`}>−</button>
                                <input aria-label={`Quantity for ${item.name}`} type="number" min="1" max="10" value={drafts[item.key] ?? String(item.quantity)} disabled={busy}
                                    onChange={e => setDrafts(c => ({ ...c, [item.key]: e.target.value }))} onBlur={e => updateQuantity(item, e.target.value)}
                                    onKeyDown={e => { if (e.key === 'Enter') e.currentTarget.blur(); }} />
                                <button type="button" disabled={busy || item.quantity >= 10} onClick={() => change(item, 1)} aria-label={`Increase ${item.name} quantity`}>+</button>
                            </div>
                            {itemErrors[item.key] && <p className="pm-cart-item-error" role="alert">{itemErrors[item.key]}</p>}
                        </article>;
                    })}
                </div>
                <a className="pm-cart-continue" href="/shop">← Continue shopping</a>
            </section>

            <aside className="pm-cart-sidebar">
                {cart.customer_authenticated && <div style={{background:'#fff',border:'1px solid #eee7e2',borderRadius:12,padding:14,marginBottom:14}}>
                    <label style={{display:'flex',gap:10,alignItems:'flex-start',fontSize:13,lineHeight:1.5,cursor:'pointer'}}>
                        <input type="checkbox" checked={!!cart.recovery_consent} onChange={e => updateRecoveryConsent(e.target.checked)} />
                        <span>Email me one reminder if I leave items in my bag. You can turn this off anytime.</span>
                    </label>
                </div>}
                <section className="pm-offers-card">
                    <div className="pm-offers-heading"><span className="pm-offer-icon">%</span><strong>Offers &amp; Coupons</strong><button type="button" className="pm-have-code" onClick={() => setCodeOpen(v => !v)}>Have a code?</button></div>
                    {codeOpen && <form className="pm-code-form" onSubmit={e => { e.preventDefault(); applyOffer(codeInput); }}>
                        <input value={codeInput} onChange={e => setCodeInput(e.target.value.toUpperCase())} placeholder="Enter coupon code" aria-label="Coupon code" />
                        <button type="submit" disabled={!codeInput.trim() || !!offerBusy}>Apply</button>
                    </form>}
                    {offerError && <p className="pm-offer-error" role="alert">{offerError}</p>}

                    {(showAllOffers ? offerList : offerList.slice(0, 2)).map(o => {
                        const applied = o.code === appliedCode;
                        const extra = o.saving - appliedDiscount;
                        const busy = offerBusy === o.code;
                        return <div className="pm-offer-wrap" key={o.code}>
                            {!applied && appliedCode && <span className="pm-swap">Swap</span>}
                            <div className={`pm-offer ${applied ? 'is-applied' : ''} ${!o.eligible ? 'is-locked' : ''}`}
                                role="button" tabIndex={o.eligible ? 0 : -1} aria-pressed={applied}
                                onClick={() => { if (o.eligible && !applied && !offerBusy) applyOffer(o.code); }}
                                onKeyDown={e => { if ((e.key === 'Enter' || e.key === ' ') && o.eligible && !applied && !offerBusy) { e.preventDefault(); applyOffer(o.code); } }}>
                                <span className="pm-offer-tab"><i>{applied ? 'APPLIED' : 'OFFER'}</i></span>
                                <span className="pm-offer-body"><b>{o.code}</b><small>{o.description || (o.type === 'percentage' ? `${Number(o.value)}% off` : `Flat ${money(o.value)} off`)}{o.min_order_amount > 0 ? ` · min ${money(o.min_order_amount)}` : ''}{o.free_shipping ? ' · free shipping' : ''}</small></span>
                                {applied
                                    ? <><span className="pm-offer-chip">−{money(appliedDiscount)} Saved</span><button type="button" className="pm-offer-remove" disabled={busy} onClick={e => { e.stopPropagation(); removeOffer(); }}>Remove</button></>
                                    : !o.eligible
                                        ? <span className="pm-offer-chip is-muted">Add {money(Number(o.min_order_amount) - subtotalNow)} more</span>
                                        : <span className="pm-offer-chip">{busy ? 'Applying…' : (appliedCode && extra > 0 ? `+${money(extra)} extra` : `Save ${money(o.saving)}`)}</span>}
                            </div>
                        </div>;
                    })}

                    {offerList.length === 0 && !appliedCode && <p className="pm-offers-empty">No offers right now. Tap “Have a code?” to enter one.</p>}
                    {offerList.length === 0 && appliedCode && <div className="pm-offer is-applied"><span className="pm-offer-tab"><i>APPLIED</i></span><span className="pm-offer-body"><b>{appliedCode}</b></span><span className="pm-offer-chip">−{money(appliedDiscount)} Saved</span><button type="button" className="pm-offer-remove" onClick={removeOffer}>Remove</button></div>}
                    {offerList.length > 2 && <button type="button" className="pm-more-offers" onClick={() => setShowAllOffers(v => !v)}>{showAllOffers ? 'Fewer offers' : 'More offers'} <span>{showAllOffers ? '‹' : '›'}</span></button>}
                </section>

                {suggestedProducts.length > 0 && <section className="pm-cart-recommendations">
                    <h2>Picked for you</h2>
                    <div className="pm-cart-recommendation-list">
                        {suggestedProducts.map(product => <article className="pm-cart-recommendation" key={product.id}>
                            <a className="pm-cart-recommendation-image" href={product.url}>
                                {product.image ? <img src={product.image} alt={product.name} loading="lazy" /> : <span>AURAN</span>}
                            </a>
                            <div className="pm-cart-recommendation-body">
                                <div className="pm-cart-recommendation-row">
                                    <span><strong>{money(product.price)}</strong>{product.mrp > product.price && <del>{money(product.mrp)}</del>}</span>
                                    {product.quick_add
                                        ? <button type="button" disabled={addingProduct === product.id} onClick={() => addRecommendation(product)} aria-label={`Add ${product.name}`}>{addingProduct === product.id ? '…' : '+'}</button>
                                        : <a className="pm-recommend-view" href={product.url} aria-label={`View ${product.name}`}>→</a>}
                                </div>
                                <a className="pm-rec-name" href={product.url}>{product.name}</a>
                            </div>
                        </article>)}
                    </div>
                    <a className="pm-more-products" href="/shop">More to explore ›</a>
                </section>}

                <section className="pm-cart-summary">
                    <h2>Order Summary</h2>
                    <div className="pm-summary-row"><span>Cart Subtotal</span><strong>{money(cart.subtotal)}</strong></div>
                    <div className="pm-summary-row"><span>Coupon{appliedCode ? ` (${appliedCode})` : ''}</span>{appliedDiscount > 0 ? <strong className="pm-free-shipping">−{money(appliedDiscount)}</strong> : <strong>—</strong>}</div>
                    {Number(summary?.gst) > 0 && <div className="pm-summary-row"><span>GST</span><strong>{money(summary.gst)}</strong></div>}
                    <div className="pm-summary-row"><span>Shipping Charges</span>{summary ? (summary.shipping ? <strong>{money(summary.shipping)}</strong> : <strong className="pm-free-shipping">FREE</strong>) : <strong>At checkout</strong>}</div>
                    {totalSavings > 0 && <div className="pm-summary-row"><span>Total savings</span><strong className="pm-free-shipping">{money(totalSavings)}</strong></div>}
                    <div className="pm-summary-divider" />
                    <div className="pm-summary-total"><span>{summary ? 'Estimated Total' : 'Subtotal'}</span><strong>{money(summary?.total ?? cart.subtotal)}</strong></div>
                    <p>Final amount, shipping and taxes are confirmed at checkout.</p>
                    {cart.items.every(item => item.available)
                        ? <a className="pm-cart-checkout" href="/checkout"><span>Proceed to checkout</span><span>→</span></a>
                        : <p className="pm-cart-item-error">Please resolve unavailable items before checkout.</p>}
                    <div className="pm-cart-trust">Secure checkout <i /> Easy order updates</div>
                </section>
            </aside>
        </div>}

        {!loading && cart?.is_empty && <section className="rn-cart-empty">
            <span className="rn-cart-empty-mark">a</span>
            <h2>Your bag is empty.</h2>
            <p>Discover pieces made for your everyday and every occasion.</p>
            <a className="rn-button" href="/shop">Explore the collection <span>↗</span></a>
        </section>}
    </main>;
}

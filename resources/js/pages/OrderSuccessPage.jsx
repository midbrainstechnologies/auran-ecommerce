import React, { useEffect, useState } from 'react';
import axios from 'axios';

const money = value => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(Number(value || 0));

export default function OrderSuccessPage() {
    const [order, setOrder] = useState(null);
    const [error, setError] = useState('');
    useEffect(() => {
        axios.get('/react-api/checkout/success', { headers: { Accept: 'application/json' } })
            .then(({ data }) => setOrder(data.order))
            .catch(() => setError('We could not find a recent order in this session.'));
    }, []);
    return <main className="rn-checkout-success">
        <div className="rn-checkout-success-mark">✓</div>
        <div className="rn-eyebrow">AURAN / ORDER CONFIRMED</div>
        <h1>Thank you.<br /><em>Feel good ahead.</em></h1>
        {error && <p>{error}</p>}
        {order && <>
            <p>Your order has been placed successfully. Keep your order reference for future updates.</p>
            <div className="rn-success-card">
                <span>Order reference</span><strong>{order.order_code}</strong>
                <span>Order total</span><strong>{money(order.total)}</strong>
                <span>Payment method</span><strong>{order.payment_method || 'Cash on Delivery'}</strong>
            </div>
            {order.items?.length > 0 && <section className="rn-success-items">
                <h2>Order details</h2>
                {order.items.map((item, index) => <div className="rn-checkout-item" key={`${item.name}-${index}`}>
                    <div><strong>{item.name}</strong><small>Qty {item.quantity} × {money(item.unit_price)}</small></div>
                    <b>{money(item.line_total)}</b>
                </div>)}
                {order.subtotal != null && <div className="rn-checkout-total-row"><span>Subtotal</span><b>{money(order.subtotal)}</b></div>}
                {order.shipping != null && <div className="rn-checkout-total-row"><span>Shipping</span><b>{Number(order.shipping) ? money(order.shipping) : 'Free'}</b></div>}
                {Number(order.gst) > 0 && <div className="rn-checkout-total-row"><span>GST</span><b>{money(order.gst)}</b></div>}
                <div className="rn-checkout-grand-total"><span>Total</span><strong>{money(order.total)}</strong></div>
            </section>}
        </>}
        <div className="rn-success-actions">
            <a className="rn-button" href="/account">View your account <span>↗</span></a>
            <a className="rn-checkout-back" href="/shop">Continue exploring</a>
        </div>
    </main>;
}

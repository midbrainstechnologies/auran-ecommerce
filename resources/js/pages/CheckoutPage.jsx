import React, { useEffect, useState } from "react";
import axios from "axios";

const money = (value) =>
    new Intl.NumberFormat("en-IN", {
        style: "currency",
        currency: "INR",
        maximumFractionDigits: 2,
    }).format(Number(value || 0));
const csrf = () =>
    document.querySelector('meta[name="csrf-token"]')?.content || "";
const post = (url, data) =>
    axios.post(url, data, {
        headers: { Accept: "application/json", "X-CSRF-TOKEN": csrf() },
    });

export default function CheckoutPage() {
    const [summary, setSummary] = useState(null);
    const [mobile, setMobile] = useState("");
    const [otp, setOtp] = useState("");
    const [otpSent, setOtpSent] = useState(false);
    const [verified, setVerified] = useState(false);
    const [paymentMethod, setPaymentMethod] = useState("COD");
    const [couponCode, setCouponCode] = useState("");
    const [couponBusy, setCouponBusy] = useState(false);
    const [selectedAddress, setSelectedAddress] = useState("");
    const [saveNewAddress, setSaveNewAddress] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState("");
    const [notice, setNotice] = useState("");
    const [pincodeLoading, setPincodeLoading] = useState(false);
    const [pincodeResult, setPincodeResult] = useState(null);
    const [pincodeError, setPincodeError] = useState("");
    const [form, setForm] = useState({
        name: "",
        email: "",
        address1: "",
        address2: "",
        city: "",
        state: "",
        pincode: "",
    });

    useEffect(() => {
        axios
            .get("/react-api/checkout/summary", {
                headers: { Accept: "application/json" },
            })
            .then(({ data }) => {
                setSummary(data);
                if (data.saved_addresses?.length) {
                    const preferred =
                        data.saved_addresses.find(
                            (address) => Number(address.is_default) === 1,
                        ) || data.saved_addresses[0];
                    setSelectedAddress(String(preferred.id));
                    setForm((current) => ({
                        ...current,
                        name:
                            preferred.name ||
                            data.customer?.name ||
                            current.name,
                        email:
                            preferred.email ||
                            data.customer?.email ||
                            current.email,
                        address1: preferred.add1 || "",
                        address2: preferred.add2 || "",
                        city: preferred.city || "",
                        state: preferred.state_id || "",
                        pincode: preferred.zip || "",
                    }));
                } else if (data.customer) {
                    setForm((current) => ({
                        ...current,
                        name: data.customer.name || "",
                        email: data.customer.email || "",
                    }));
                }
                if (
                    data.customer?.mobile &&
                    /^[6-9][0-9]{9}$/.test(data.customer.mobile)
                ) {
                    setMobile(data.customer.mobile);
                    setVerified(true);
                    setNotice(
                        "You are signed in. Your saved customer details are ready for checkout.",
                    );
                }
            })
            .catch((err) =>
                setError(
                    err.response?.data?.message ||
                        "Your bag could not be loaded.",
                ),
            );
    }, []);

    const update = (e) => {
        setSelectedAddress("");
        setForm((current) => ({ ...current, [e.target.name]: e.target.value }));
    };

    const checkPincode = async () => {
        setPincodeError("");
        setPincodeResult(null);

        if (!/^[0-9]{6}$/.test(form.pincode)) {
            setPincodeError("Please enter a valid 6-digit PIN code.");
            return;
        }

        setPincodeLoading(true);

        try {
            const { data } = await post("/react-api/pincode-check", {
                pincode: form.pincode,
            });

            setPincodeResult(data.data);
        } catch (err) {
            setPincodeError(
                err.response?.data?.message ||
                    "Unable to check delivery availability. Please try again.",
            );
        } finally {
            setPincodeLoading(false);
        }
    };

    const sendOtp = async (e) => {
        e.preventDefault();
        setBusy(true);
        setError("");
        setNotice("");
        setVerified(false);
        setOtpSent(false);
        try {
            const { data } = await post("/react-api/checkout/send-demo-otp", {
                mobile,
            });
            setOtpSent(true);
            setNotice(`${data.message} Demo code: ${data.demo_otp}`);
        } catch (err) {
            setError(
                err.response?.data?.message ||
                    "Could not generate the demo OTP.",
            );
        } finally {
            setBusy(false);
        }
    };

    const verifyOtp = async (e) => {
        e.preventDefault();
        setBusy(true);
        setError("");
        setNotice("");
        try {
            const { data } = await post("/react-api/checkout/verify-demo-otp", {
                mobile,
                otp,
            });
            setVerified(true);
            setNotice(data.message);
            if (data.customer)
                setForm((current) => ({
                    ...current,
                    name: data.customer.name || current.name,
                    email: data.customer.email || current.email,
                }));
        } catch (err) {
            setError(err.response?.data?.message || "OTP verification failed.");
        } finally {
            setBusy(false);
        }
    };

    const applyCoupon = async () => {
        const code = couponCode.trim();
        if (!code) return;
        setCouponBusy(true);
        setError("");
        setNotice("");
        try {
            const { data } = await post("/react-api/checkout/coupon/apply", {
                code,
            });
            setNotice(data.message);
            const { data: refreshed } = await axios.get(
                "/react-api/checkout/summary",
                { headers: { Accept: "application/json" } },
            );
            setSummary(refreshed);
            setCouponCode(refreshed.coupon?.code || code.toUpperCase());
        } catch (err) {
            setError(
                err.response?.data?.errors
                    ? Object.values(err.response.data.errors).flat().join(" ")
                    : err.response?.data?.message ||
                          "Could not apply this coupon.",
            );
        } finally {
            setCouponBusy(false);
        }
    };

    const removeCoupon = async () => {
        setCouponBusy(true);
        setError("");
        try {
            await axios.delete("/react-api/checkout/coupon", {
                headers: { Accept: "application/json", "X-CSRF-TOKEN": csrf() },
            });
            setCouponCode("");
            const { data } = await axios.get("/react-api/checkout/summary", {
                headers: { Accept: "application/json" },
            });
            setSummary(data);
            setNotice("Coupon removed.");
        } catch (err) {
            setError(err.response?.data?.message || "Could not remove coupon.");
        } finally {
            setCouponBusy(false);
        }
    };

    const placeOrder = async (e) => {
        e.preventDefault();
        setBusy(true);
        setError("");
        setNotice("");
        try {
            // An empty selection means the customer chose to enter a new address.
            // Do not silently fall back to the default saved address.
            const addressIdForOrder = selectedAddress || "";
            if (paymentMethod === "COD") {
                await post("/react-api/checkout/place-order", {
                    ...form,
                    mobile,
                    address_id: addressIdForOrder || null,
                    save_address: saveNewAddress,
                    payment_method: "COD",
                });
                window.location.assign("/order-success");
                return;
            }

            const { data: paymentOrder } = await post(
                "/react-api/checkout/razorpay/order",
                {
                    ...form,
                    mobile,
                    address_id: addressIdForOrder || null,
                    save_address: saveNewAddress,
                },
            );
            const loadRazorpay = () =>
                new Promise((resolve, reject) => {
                    if (window.Razorpay) return resolve(true);
                    const script = document.createElement("script");
                    script.src = "https://checkout.razorpay.com/v1/checkout.js";
                    script.onload = () => resolve(true);
                    script.onerror = () =>
                        reject(
                            new Error("Razorpay checkout could not be loaded."),
                        );
                    document.body.appendChild(script);
                });
            await loadRazorpay();
            const razorpay = new window.Razorpay({
                key: paymentOrder.key,
                amount: paymentOrder.amount,
                currency: paymentOrder.currency,
                name: "Auran Jewellery",
                description: `Order ${paymentOrder.order.code}`,
                order_id: paymentOrder.razorpay_order_id,
                prefill: {
                    name: form.name,
                    email: form.email,
                    contact: mobile,
                },
                theme: { color: "#3F3529" },
                handler: async (response) => {
                    try {
                        await post(
                            "/react-api/checkout/razorpay/verify",
                            response,
                        );
                        window.location.assign("/order-success");
                    } catch (verifyError) {
                        const errors = verifyError.response?.data?.errors;
                        setError(
                            errors
                                ? Object.values(errors).flat().join(" ")
                                : verifyError.response?.data?.message ||
                                      "Payment verification failed. Please contact support before retrying.",
                        );
                        setBusy(false);
                    }
                },
                modal: { ondismiss: () => setBusy(false) },
            });
            razorpay.open();
        } catch (err) {
            const errors = err.response?.data?.errors;
            setError(
                errors
                    ? Object.values(errors).flat().join(" ")
                    : err.message ||
                          err.response?.data?.message ||
                          "We could not start checkout.",
            );
            setBusy(false);
        }
    };

    if (error && !summary)
        return (
            <main className="rn-checkout-wrap">
                <p className="rn-checkout-error">{error}</p>
                <a href="/cart">Return to bag</a>
            </main>
        );
    if (summary && !summary.items.length)
        return (
            <main className="rn-checkout-wrap">
                <h1>Your bag is empty</h1>
                <a href="/shop">Continue shopping</a>
            </main>
        );

    return (
        <main className="rn-checkout-wrap">
            <div className="rn-eyebrow">AURAN / SECURE CHECKOUT</div>
            <h1>
                Almost <em>yours.</em>
            </h1>
            <p className="rn-checkout-intro">
                A few details for a smooth delivery.
            </p>
            {error && (
                <div
                    className="rn-checkout-alert rn-checkout-error"
                    role="alert"
                >
                    {error}
                </div>
            )}
            {notice && (
                <div
                    className="rn-checkout-alert rn-checkout-notice"
                    role="status"
                >
                    {notice}
                </div>
            )}
            <div className="rn-checkout-grid">
                <section className="rn-checkout-form">
                    {!summary?.authenticated && (
                        <div className="rn-checkout-section rn-checkout-signin-prompt">
                            <p>Already have an Auran account?</p>
                            <a href="/account?return=checkout">
                                Sign in to use your saved details <span>↗</span>
                            </a>
                            <small>
                                Or continue below as a guest — no account is
                                required.
                            </small>
                        </div>
                    )}
                    {summary?.authenticated && (
                        <div className="rn-checkout-section rn-checkout-signedin-note">
                            <p>
                                Signed in as{" "}
                                <strong>{summary.customer?.name}</strong>
                            </p>
                            <small>
                                Your saved addresses are available below. You
                                can still update the delivery details for this
                                order.
                            </small>
                        </div>
                    )}
                    <section className="rn-checkout-section">
                        <div className="rn-checkout-step">
                            <span>01</span>
                            <div>
                                <h2>Mobile number</h2>
                                <p>
                                    {summary?.authenticated
                                        ? "Your account mobile number will be used for order updates."
                                        : "We'll use this number for your order updates."}
                                </p>
                            </div>
                        </div>
                        {!verified && (
                            <form
                                className="rn-checkout-otp-row"
                                onSubmit={sendOtp}
                            >
                                <label>
                                    <span>10-digit mobile number</span>
                                    <input
                                        value={mobile}
                                        onChange={(e) => {
                                            setMobile(
                                                e.target.value
                                                    .replace(/\D/g, "")
                                                    .slice(0, 10),
                                            );
                                            setVerified(false);
                                        }}
                                        inputMode="numeric"
                                        autoComplete="tel"
                                        placeholder="e.g. 9876543210"
                                        required
                                    />
                                </label>
                                <button
                                    type="submit"
                                    disabled={busy || mobile.length !== 10}
                                >
                                    {otpSent ? "Resend OTP" : "Get OTP"}
                                </button>
                            </form>
                        )}
                        {otpSent && !verified && (
                            <form
                                className="rn-checkout-otp-row rn-checkout-verify"
                                onSubmit={verifyOtp}
                            >
                                <label>
                                    <span>Enter demo OTP</span>
                                    <input
                                        value={otp}
                                        onChange={(e) =>
                                            setOtp(
                                                e.target.value
                                                    .replace(/\D/g, "")
                                                    .slice(0, 6),
                                            )
                                        }
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        placeholder="6-digit OTP"
                                        required
                                    />
                                </label>
                                <button
                                    type="submit"
                                    disabled={busy || otp.length !== 6}
                                >
                                    Verify
                                </button>
                            </form>
                        )}
                        {verified && (
                            <p className="rn-checkout-verified">
                                ✓ Mobile number verified
                            </p>
                        )}
                        {!verified && (
                            <small className="rn-checkout-demo-note">
                                Guest checkout demo mode only: use OTP 123456.
                                No SMS is sent.
                            </small>
                        )}
                    </section>

                    <form onSubmit={placeOrder}>
                        <fieldset
                            disabled={!verified || busy}
                            className="rn-checkout-section rn-checkout-disabled-section"
                        >
                            <div className="rn-checkout-step">
                                <span>02</span>
                                <div>
                                    <h2>Delivery details</h2>
                                    <p>Where should we deliver your order?</p>
                                </div>
                            </div>
                            {summary?.saved_addresses?.length > 0 && (
                                <label className="rn-field-full rn-saved-address-select">
                                    <span>Use a saved address</span>
                                    <select
                                        value={selectedAddress}
                                        onChange={(e) => {
                                            const id = e.target.value;
                                            setSelectedAddress(id);
                                            const a =
                                                summary.saved_addresses.find(
                                                    (item) =>
                                                        String(item.id) === id,
                                                );
                                            if (a)
                                                setForm((current) => ({
                                                    ...current,
                                                    name:
                                                        a.name || current.name,
                                                    email:
                                                        a.email ||
                                                        current.email,
                                                    address1: a.add1 || "",
                                                    address2: a.add2 || "",
                                                    city: a.city || "",
                                                    state: a.state_id || "",
                                                    pincode: a.zip || "",
                                                }));
                                        }}
                                    >
                                        <option value="">
                                            Enter a new address
                                        </option>
                                        {summary.saved_addresses.map((a) => (
                                            <option
                                                key={a.id}
                                                value={String(a.id)}
                                            >
                                                {a.name} — {a.add1}, {a.city} (
                                                {a.zip})
                                                {Number(a.is_default) === 1
                                                    ? " · Default"
                                                    : ""}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            <label className="rn-field-full">
                                <input
                                    type="checkbox"
                                    checked={saveNewAddress}
                                    onChange={(e) =>
                                        setSaveNewAddress(e.target.checked)
                                    }
                                />{" "}
                                Save this address to my account when placing the
                                order
                            </label>
                            <div className="rn-checkout-fields">
                                <label className="rn-field-full">
                                    <span>Full name *</span>
                                    <input
                                        name="name"
                                        value={form.name}
                                        onChange={update}
                                        required
                                        autoComplete="name"
                                    />
                                </label>
                                <label className="rn-field-full">
                                    <span>Email address (optional)</span>
                                    <input
                                        type="email"
                                        name="email"
                                        value={form.email}
                                        onChange={update}
                                        autoComplete="email"
                                        placeholder="For order communication"
                                    />
                                </label>
                                <label className="rn-field-full">
                                    <span>Address line 1 *</span>
                                    <input
                                        name="address1"
                                        value={form.address1}
                                        onChange={update}
                                        required
                                        autoComplete="address-line1"
                                    />
                                </label>
                                <label className="rn-field-full">
                                    <span>Address line 2</span>
                                    <input
                                        name="address2"
                                        value={form.address2}
                                        onChange={update}
                                        autoComplete="address-line2"
                                    />
                                </label>
                                <label>
                                    <span>City *</span>
                                    <input
                                        name="city"
                                        value={form.city}
                                        onChange={update}
                                        required
                                        autoComplete="address-level2"
                                    />
                                </label>
                                <label>
                                    <span>State *</span>
                                    <input
                                        name="state"
                                        value={form.state}
                                        onChange={update}
                                        required
                                        autoComplete="address-level1"
                                    />
                                </label>
                                <label>
                                    <span>PIN code *</span>
                                    <input
                                        name="pincode"
                                        value={form.pincode}
                                        onChange={(e) => {
                                            setForm((current) => ({
                                                ...current,
                                                pincode: e.target.value
                                                    .replace(/\D/g, "")
                                                    .slice(0, 6),
                                            }));
                                            setPincodeResult(null);
                                            setPincodeError("");
                                        }}
                                        required
                                        inputMode="numeric"
                                        autoComplete="postal-code"
                                    />
                                </label>

                                <div className="rn-checkout-pincode-check">
                                    <button
                                        type="button"
                                        onClick={checkPincode}
                                        disabled={
                                            pincodeLoading ||
                                            form.pincode.length !== 6
                                        }
                                    >
                                        {pincodeLoading
                                            ? "Checking..."
                                            : "Check delivery"}
                                    </button>

                                    {pincodeError && (
                                        <p className="is-error" role="alert">
                                            {pincodeError}
                                        </p>
                                    )}

                                    {pincodeResult && (
                                        <p
                                            className={
                                                pincodeResult.serviceable
                                                    ? "is-success"
                                                    : "is-error"
                                            }
                                            role="status"
                                        >
                                            {pincodeResult.serviceable
                                                ? `Delivery available in ${pincodeResult.city}, ${pincodeResult.state}. Estimated delivery: ${pincodeResult.eta_days} days. COD available.`
                                                : "Sorry, delivery is not available at this PIN code."}
                                        </p>
                                    )}
                                </div>
                            </div>
                            <div className="rn-checkout-step rn-checkout-payment-step">
                                <span>03</span>
                                <div>
                                    <h2>Payment</h2>
                                    <p>Choose how you'd like to pay.</p>
                                </div>
                            </div>
                            <div className="rn-checkout-payment-options">
                                <label
                                    className={`rn-checkout-payment-option ${paymentMethod === "COD" ? "is-selected" : ""}`}
                                >
                                    <input
                                        type="radio"
                                        name="payment_method"
                                        value="COD"
                                        checked={paymentMethod === "COD"}
                                        onChange={() => setPaymentMethod("COD")}
                                    />
                                    <span>
                                        <strong>Cash on Delivery</strong>
                                        <small>Pay at your doorstep</small>
                                    </span>
                                </label>
                                <label
                                    className={`rn-checkout-payment-option ${paymentMethod === "RAZORPAY" ? "is-selected" : ""}`}
                                >
                                    <input
                                        type="radio"
                                        name="payment_method"
                                        value="RAZORPAY"
                                        checked={paymentMethod === "RAZORPAY"}
                                        disabled={!summary?.razorpay_enabled}
                                        onChange={() =>
                                            setPaymentMethod("RAZORPAY")
                                        }
                                    />
                                    <span>
                                        <strong>Pay Online</strong>
                                        <small>
                                            {summary?.razorpay_enabled
                                                ? "UPI, cards, net banking &amp; wallets via Razorpay"
                                                : "Temporarily unavailable — online payments will be enabled soon"}
                                        </small>
                                    </span>
                                </label>
                            </div>
                            <button
                                className="rn-checkout-place"
                                type="submit"
                                disabled={
                                    !verified ||
                                    busy ||
                                    !summary?.all_items_available
                                }
                            >
                                {busy
                                    ? "Please wait…"
                                    : paymentMethod === "COD"
                                      ? "Place order"
                                      : "Continue to secure payment"}{" "}
                                <span>↗</span>
                            </button>
                            <small className="rn-checkout-terms">
                                By placing your order, you agree to our store
                                terms and policies.
                            </small>
                        </fieldset>
                    </form>
                </section>

                <aside className="rn-checkout-summary">
                    <div className="rn-eyebrow">YOUR ORDER</div>
                    <h2>Order summary</h2>
                    {summary && !summary.all_items_available && (
                        <p className="rn-checkout-error" role="alert">
                            One or more items are no longer available in the
                            selected quantity. Return to your bag to update
                            them.
                        </p>
                    )}
                    {!summary && <p>Loading your bag…</p>}
                    {summary?.items.map((item, index) => (
                        <div
                            className="rn-checkout-item"
                            key={`${item.product_id}-${item.variant_id || "base"}-${index}`}
                        >
                            <div>
                                <strong>{item.name}</strong>
                                {item.variant_label && (
                                    <small>{item.variant_label}</small>
                                )}
                                <small>
                                    Qty {item.quantity} ×{" "}
                                    {money(item.unit_price)}
                                </small>
                                {!item.available && (
                                    <small className="rn-cart-stock-warning">
                                        Currently unavailable
                                    </small>
                                )}
                            </div>
                            <b>{money(item.line_total)}</b>
                        </div>
                    ))}
                    <div
                        className="rn-checkout-coupon"
                        style={{
                            margin: "16px 0",
                            padding: "14px",
                            border: "1px solid #deded6",
                            borderRadius: "10px",
                        }}
                    >
                        <strong
                            style={{ display: "block", marginBottom: "8px" }}
                        >
                            Have a coupon?
                        </strong>
                        {summary?.coupon ? (
                            <div
                                style={{
                                    display: "flex",
                                    justifyContent: "space-between",
                                    gap: "10px",
                                    alignItems: "center",
                                }}
                            >
                                <span>
                                    <b>{summary.coupon.code}</b>
                                    <small style={{ display: "block" }}>
                                        You saved{" "}
                                        {money(summary.coupon.discount)}
                                    </small>
                                </span>
                                <button
                                    type="button"
                                    onClick={removeCoupon}
                                    disabled={couponBusy}
                                >
                                    Remove
                                </button>
                            </div>
                        ) : (
                            <div style={{ display: "flex", gap: "8px" }}>
                                <input
                                    aria-label="Coupon code"
                                    value={couponCode}
                                    onChange={(e) =>
                                        setCouponCode(
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="Enter code"
                                    style={{
                                        minWidth: 0,
                                        flex: 1,
                                        padding: "10px",
                                        border: "1px solid #ccc",
                                        borderRadius: "6px",
                                    }}
                                />
                                <button
                                    type="button"
                                    onClick={applyCoupon}
                                    disabled={couponBusy || !couponCode.trim()}
                                >
                                    {couponBusy ? "Applying…" : "Apply"}
                                </button>
                            </div>
                        )}
                    </div>
                    {summary && (
                        <>
                            <div className="rn-checkout-total-row">
                                <span>Subtotal</span>
                                <b>{money(summary.subtotal)}</b>
                            </div>
                            <div className="rn-checkout-total-row">
                                <span>Shipping</span>
                                <b>
                                    {summary.shipping
                                        ? money(summary.shipping)
                                        : "Free"}
                                </b>
                            </div>
                            {summary.discount > 0 && (
                                <div className="rn-checkout-total-row">
                                    <span>Coupon discount</span>
                                    <b>-{money(summary.discount)}</b>
                                </div>
                            )}
                            {summary.gst > 0 && (
                                <div className="rn-checkout-total-row">
                                    <span>GST</span>
                                    <b>{money(summary.gst)}</b>
                                </div>
                            )}
                            <div className="rn-checkout-grand-total">
                                <span>Total</span>
                                <strong>{money(summary.total)}</strong>
                            </div>
                        </>
                    )}
                    <a href="/cart" className="rn-checkout-back">
                        ← Return to bag
                    </a>
                </aside>
            </div>
        </main>
    );
}

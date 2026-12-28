import React, { useEffect, useState } from "react";
import axios from "axios";
import { signInWithPopup, signOut } from "firebase/auth";
import { auth, googleProvider } from "../config/firebase";
import "../../css/auran-wishlist.css";

const money = (value) =>
    new Intl.NumberFormat("en-IN", {
        style: "currency",
        currency: "INR",
        maximumFractionDigits: 2,
    }).format(Number(value || 0));
const headers = () => ({
    Accept: "application/json",
});
const post = (url, data) => axios.post(url, data, { headers: headers() });

export default function AccountPage() {
    const [account, setAccount] = useState(null);
    const [wishlist, setWishlist] = useState([]);
    const [mobile, setMobile] = useState("");
    const [otp, setOtp] = useState("");
    const [otpSent, setOtpSent] = useState(false);
    const [emailOtp, setEmailOtp] = useState("");
    const [emailOtpPending, setEmailOtpPending] = useState(false);
    const [verified, setVerified] = useState(false);
    const [profile, setProfile] = useState({ name: "", email: "", mobile: "" });
    const [profileEdit, setProfileEdit] = useState({ name: "", mobile: "" });
    const [editingAddressId, setEditingAddressId] = useState(null);
    const [address, setAddress] = useState({
        name: "",
        mobile: "",
        email: "",
        address1: "",
        address2: "",
        city: "",
        state: "",
        pincode: "",
    });
    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    const [resetOtp, setResetOtp] = useState("");
    const [newPassword, setNewPassword] = useState("");
    const [newPasswordConfirmation, setNewPasswordConfirmation] = useState("");
    const [resetCodeSent, setResetCodeSent] = useState(false);
    const [mode, setMode] = useState("login");
    const [error, setError] = useState("");
    const [notice, setNotice] = useState("");
    const [busy, setBusy] = useState(false);
    const [selectedOrder, setSelectedOrder] = useState(null);
    const [orderLoading, setOrderLoading] = useState(false);
    const [loadingOrderId, setLoadingOrderId] = useState(null);
    const [orderHistory, setOrderHistory] = useState({
        data: [],
        current_page: 1,
        last_page: 1,
        total: 0,
    });
    const [orderSearch, setOrderSearch] = useState("");
    const [orderStatus, setOrderStatus] = useState("all");
    const [orderPage, setOrderPage] = useState(1);
    const [ordersLoading, setOrdersLoading] = useState(false);

    const [reorderFeedback, setReorderFeedback] = useState("");

    const fetchOrderHistory = async (
        page = orderPage,
        status = orderStatus,
        search = orderSearch,
    ) => {
        setOrdersLoading(true);
        try {
            const { data } = await axios.get("/react-api/account/orders", {
                headers: headers(),
                params: { page, status, q: search.trim() },
            });
            setOrderHistory(data);
        } catch (err) {
            setError(
                err.response?.data?.message || "Could not load order history.",
            );
        } finally {
            setOrdersLoading(false);
        }
    };

    const load = () =>
        axios
            .get("/react-api/account", { headers: headers() })
            .then(async ({ data }) => {
                setAccount(data);
                if (data.authenticated) await fetchOrderHistory(1, "all", "");
                if (data.customer)
                    setProfileEdit({
                        name: data.customer.name || "",
                        mobile: data.customer.mobile || "",
                    });
                try {
                    const response = await axios.get("/react-api/wishlist", {
                        headers: headers(),
                    });
                    const items = response.data.items || [];
                    setWishlist(items);
                    window.dispatchEvent(
                        new CustomEvent("auran-wishlist-changed", {
                            detail: { items },
                        }),
                    );
                } catch (_) {
                    setWishlist([]);
                    window.dispatchEvent(
                        new CustomEvent("auran-wishlist-changed", {
                            detail: { items: [] },
                        }),
                    );
                }
                const returnToCheckout =
                    new URLSearchParams(window.location.search).get(
                        "return",
                    ) === "checkout";
                if (data.authenticated && returnToCheckout)
                    window.location.assign("/checkout");
                return data;
            });
    const attachFirebaseUser = async (user) => {
        await user.reload();
        // Always sync the Firebase identity to MySQL immediately, even when email is unverified.
        const idToken = await user.getIdToken(true);
        const { data } = await post("/react-api/account/firebase-login", {
            id_token: idToken,
        });
        if (data.pending) {
            await load();
            setNotice(
                user.emailVerified
                    ? "Your registration has been saved and is pending approval."
                    : "Your registration has been saved. Please verify your email; your database record is already created and is pending approval.",
            );
            return;
        }
        window.location.reload();
        return;
    };

    useEffect(() => {
        load().catch(() => setError("Could not load your account."));
    }, []);

    useEffect(() => {
        if (account?.authenticated && window.location.hash === "#wishlist") {
            window.setTimeout(
                () =>
                    document
                        .getElementById("wishlist")
                        ?.scrollIntoView({ behavior: "smooth" }),
                120,
            );
        }
    }, [account?.authenticated]);

    const withBusy = async (action) => {
        setBusy(true);
        setError("");
        setNotice("");
        try {
            await action();
        } catch (err) {
            const code = err.code || "";
            const messages = {
                "auth/popup-closed-by-user":
                    "Google sign-in was closed before completion.",
                "auth/unauthorized-domain":
                    "This local domain is not authorized in Firebase Authentication settings.",
            };
            setError(
                messages[code] ||
                    err.response?.data?.message ||
                    err.message ||
                    "Authentication could not be completed.",
            );
        } finally {
            setBusy(false);
        }
    };

    const googleLogin = () =>
        withBusy(async () => {
            const result = await signInWithPopup(auth, googleProvider);
            await attachFirebaseUser(result.user);
        });

    const emailSubmit = (e) => {
        e.preventDefault();
        withBusy(async () => {
            if (mode === "forgot") {
                const { data } = await post(
                    "/react-api/account/password/forgot",
                    { email: email.trim() },
                );
                setResetCodeSent(true);
                setNotice(data.message);
            } else if (mode === "register") {
                const { data } = await post(
                    "/react-api/account/email-register",
                    {
                        name: profile.name,
                        email: email.trim(),
                        mobile: profile.mobile,
                        password,
                        password_confirmation: password,
                    },
                );
                setEmailOtpPending(true);
                setNotice(data.message);
            } else {
                const { data } = await post("/react-api/account/email-login", {
                    email: email.trim(),
                    password,
                });
                if (data.pending) {
                    setEmailOtpPending(true);
                    setNotice(data.message);
                } else {
                    window.location.reload();
                    return;
                }
            }
        });
    };

    const submitPasswordReset = (e) => {
        e.preventDefault();
        withBusy(async () => {
            const { data } = await post("/react-api/account/password/reset", {
                email: email.trim(),
                otp: resetOtp,
                password: newPassword,
                password_confirmation: newPasswordConfirmation,
            });
            setMode("login");
            setResetCodeSent(false);
            setResetOtp("");
            setNewPassword("");
            setNewPasswordConfirmation("");
            setPassword("");
            setNotice(data.message);
        });
    };

    const verifyEmailOtp = (e) => {
        e.preventDefault();
        withBusy(async () => {
            const { data } = await post("/react-api/account/email-otp/verify", {
                otp: emailOtp,
            });
            window.location.reload();
            return;
        });
    };

    const resendEmailOtp = () =>
        withBusy(async () => {
            const { data } = await post(
                "/react-api/account/email-otp/resend",
                {},
            );
            setNotice(data.message);
        });

    const sendOtp = (e) => {
        e.preventDefault();
        withBusy(async () => {
            const { data } = await post("/react-api/checkout/send-demo-otp", {
                mobile,
            });
            setOtpSent(true);
            setNotice(`${data.message} Demo code: ${data.demo_otp}`);
        });
    };
    const verify = (e) => {
        e.preventDefault();
        withBusy(async () => {
            const { data } = await post("/react-api/checkout/verify-demo-otp", {
                mobile,
                otp,
            });
            setVerified(true);
            setNotice(data.message);
            if (data.customer_exists) await load();
            else setAccount({ authenticated: false, needs_profile: true });
        });
    };
    const createAccount = (e) => {
        e.preventDefault();
        withBusy(async () => {
            await post("/react-api/account/register", profile);
            await load();
            setNotice("Your account is ready.");
        });
    };
    const saveProfile = (e) => {
        e.preventDefault();
        withBusy(async () => {
            await axios.put("/react-api/account/profile", profileEdit, {
                headers: headers(),
            });
            await load();
            setNotice("Profile updated successfully.");
        });
    };
    const saveAddress = (e) => {
        e.preventDefault();
        withBusy(async () => {
            const wasEditing = Boolean(editingAddressId);
            if (wasEditing)
                await axios.put(
                    `/react-api/account/addresses/${editingAddressId}`,
                    address,
                    { headers: headers() },
                );
            else await post("/react-api/account/addresses", address);
            await load();
            setEditingAddressId(null);
            setAddress({
                name: account.customer.name,
                mobile: account.customer.mobile,
                email: account.customer.email || "",
                address1: "",
                address2: "",
                city: "",
                state: "",
                pincode: "",
            });
            setNotice(
                wasEditing ? "Address updated." : "Delivery address saved.",
            );
        });
    };
    const editAddress = (a) => {
        setEditingAddressId(a.id);
        setAddress({
            name: a.name || "",
            mobile: a.mobile || "",
            email: a.email || "",
            address1: a.add1 || "",
            address2: a.add2 || "",
            city: a.city || "",
            state: a.state_id || "",
            pincode: a.zip || "",
        });
    };
    const removeAddress = (id) =>
        withBusy(async () => {
            if (!window.confirm("Remove this saved address?")) return;
            await axios.delete(`/react-api/account/addresses/${id}`, {
                headers: headers(),
            });
            await load();
            if (editingAddressId === id) setEditingAddressId(null);
            setNotice("Address removed.");
        });
    const makeDefaultAddress = (id) =>
        withBusy(async () => {
            await post(`/react-api/account/addresses/${id}/default`, {});
            await load();
            setNotice("Default delivery address updated.");
        });
    const viewOrder = async (id) => {
        setOrderLoading(true);
        setLoadingOrderId(id);
        setError("");
        setSelectedOrder(null);
        try {
            const { data } = await axios.get(
                `/react-api/account/orders/${id}`,
                { headers: headers() },
            );
            setSelectedOrder(data.order);
        } catch (e) {
            setError(e.response?.data?.message || "Could not load this order.");
        } finally {
            setOrderLoading(false);
            setLoadingOrderId(null);
        }
    };
    const reorderOrder = (order) =>
        withBusy(async () => {
            setReorderFeedback("");
            const lines = (order?.items || []).filter(
                (item) => item.product_id && item.variant_id,
            );
            if (!lines.length) {
                setReorderFeedback(
                    "No reorderable items were found in this order. The order may not contain saved product variants.",
                );
                return;
            }

            let addedLines = 0;
            let addedUnits = 0;
            const partial = [];
            const unavailable = [];

            for (const item of lines) {
                const requestedQuantity = Math.min(
                    10,
                    Math.max(1, Number(item.quantity) || 1),
                );
                try {
                    const { data } = await axios.post(
                        "/react-api/cart/items",
                        {
                            product_id: Number(item.product_id),
                            variant_id: Number(item.variant_id),
                            quantity: requestedQuantity,
                            allow_partial: true,
                        },
                        { headers: headers() },
                    );

                    const addedQuantity = Number(
                        data.added_quantity ?? requestedQuantity,
                    );
                    if (addedQuantity > 0) {
                        addedLines += 1;
                        addedUnits += addedQuantity;
                    }
                    if (data.was_limited || addedQuantity < requestedQuantity) {
                        partial.push(
                            `${item.product_name || "An item"}: added ${addedQuantity} of ${requestedQuantity}`,
                        );
                    }
                } catch (err) {
                    const message =
                        err.response?.data?.message || "currently unavailable";
                    unavailable.push(
                        `${item.product_name || "An item"}: ${message}`,
                    );
                }
            }

            const { data: cart } = await axios.get("/react-api/cart", {
                headers: headers(),
            });
            window.dispatchEvent(
                new CustomEvent("auran-cart-changed", { detail: cart }),
            );

            const summary = [];
            if (addedLines > 0) {
                summary.push(
                    `Added ${addedLines} ${addedLines === 1 ? "item" : "items"} (${addedUnits} ${addedUnits === 1 ? "unit" : "units"}) to your bag.`,
                );
            }
            if (partial.length > 0) {
                const partialNames = partial.map(
                    (entry) => entry.split(":")[0],
                );
                summary.push(
                    `Some quantities were reduced to match current stock: ${partialNames.join(", ")}.`,
                );
            }
            if (unavailable.length > 0) {
                const unavailableNames = unavailable.map(
                    (entry) => entry.split(":")[0],
                );
                const count = unavailableNames.length;
                summary.push(
                    `${count} ${count === 1 ? "item could" : "items could"} not be added because ${count === 1 ? "its selected option is" : "their selected options are"} no longer available: ${unavailableNames.join(", ")}. Please check the product pages for current options.`,
                );
            }
            if (summary.length === 0) {
                summary.push(
                    "No items from this order could be added. Please check product availability and try again.",
                );
            }
            setReorderFeedback(summary.join(" "));
        });

    const cancelOrder = (id) =>
        withBusy(async () => {
            const reason = window.prompt(
                "Optional: tell us why you are cancelling this order.",
                "",
            );
            if (reason === null) return;
            if (!window.confirm("Are you sure you want to cancel this order?"))
                return;
            const { data } = await post(
                `/react-api/account/orders/${id}/cancel`,
                { reason },
            );
            setNotice(
                data.message +
                    (data.refund_message ? ` ${data.refund_message}` : ""),
            );
            await load();
            const refreshed = await axios.get(
                `/react-api/account/orders/${id}`,
                { headers: headers() },
            );
            setSelectedOrder(refreshed.data.order);
        });

    const removeWishlistItem = (id) =>
        withBusy(async () => {
            await axios.delete(`/react-api/wishlist/${id}`, {
                headers: headers(),
            });
            setWishlist((items) => {
                const next = items.filter(
                    (item) => String(item.wishlist_id) !== String(id),
                );
                window.dispatchEvent(
                    new CustomEvent("auran-wishlist-changed", {
                        detail: { items: next },
                    }),
                );
                return next;
            });
            setNotice("Removed from your wishlist.");
        });
    const addWishlistItemToBag = (item) =>
        withBusy(async () => {
            if (item.has_variants && !item.variant_id) {
                window.location.assign(item.url);
                return;
            }
            if (item.variant_id && Number(item.stock || 0) < 1) {
                setNotice(
                    "This selected option is currently out of stock. Please choose another option.",
                );
                return;
            }
            const csrf =
                document.querySelector('meta[name="csrf-token"]')?.content ||
                "";
            const { data } = await axios.post(
                "/react-api/cart/items",
                {
                    product_id: item.product_id,
                    variant_id: item.variant_id || null,
                    quantity: 1,
                },
                {
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": csrf,
                    },
                },
            );
            window.dispatchEvent(
                new CustomEvent("auran-cart-changed", { detail: data }),
            );
            setNotice(data.message || "Added to your bag.");
        });
    const logout = () =>
    withBusy(async () => {
        await post("/react-api/account/logout", {});

        await signOut(auth).catch(() => {});

        window.location.reload();
    });

    if (!account)
        return (
            <main className="rn-account">
                <p>Loading your account…</p>
            </main>
        );
    return (
        <main className="rn-account">
            <div className="rn-eyebrow">AURAN / YOUR ACCOUNT</div>
            <h1>
                Your wellness, <em>your way.</em>
            </h1>
            {error && (
                <div className="rn-checkout-alert rn-checkout-error">
                    {error}
                </div>
            )}
            {notice && (
                <div className="rn-checkout-alert rn-checkout-notice">
                    {notice}
                </div>
            )}
            {!account.authenticated && !account.needs_profile && (
                <>
                    <section className="rn-account-panel">
                        <h2>Welcome to Auran</h2>
                        <p>
                            Sign in or create an account to manage your orders
                            and delivery addresses.
                        </p>
                        <button
                            type="button"
                            className="rn-google-signin"
                            disabled={busy}
                            onClick={googleLogin}
                        >
                            <span className="rn-google-mark">G</span> Continue
                            with Google
                        </button>
                        <div className="rn-account-or">
                            <span>OR USE EMAIL</span>
                        </div>
                        {mode === "register" && (
                            <>
                                <input
                                    className="rn-account-full-input"
                                    placeholder="Full name"
                                    value={profile.name}
                                    onChange={(e) =>
                                        setProfile({
                                            ...profile,
                                            name: e.target.value,
                                        })
                                    }
                                    required
                                />
                                <input
                                    className="rn-account-full-input"
                                    placeholder="10-digit mobile number"
                                    inputMode="numeric"
                                    value={profile.mobile}
                                    onChange={(e) =>
                                        setProfile({
                                            ...profile,
                                            mobile: e.target.value
                                                .replace(/\D/g, "")
                                                .slice(0, 10),
                                        })
                                    }
                                    pattern="[6-9][0-9]{9}"
                                    maxLength={10}
                                    required
                                />
                            </>
                        )}
                        {mode === "forgot" ? (
                            <>
                                <form
                                    className="rn-account-form"
                                    onSubmit={emailSubmit}
                                >
                                    <input
                                        type="email"
                                        autoComplete="email"
                                        placeholder="Registered email address"
                                        value={email}
                                        onChange={(e) =>
                                            setEmail(e.target.value)
                                        }
                                        required
                                    />
                                    <button disabled={busy}>
                                        Send password reset code
                                    </button>
                                </form>
                                {resetCodeSent && (
                                    <form
                                        className="rn-account-form"
                                        onSubmit={submitPasswordReset}
                                    >
                                        <input
                                            inputMode="numeric"
                                            placeholder="6-digit reset code"
                                            value={resetOtp}
                                            onChange={(e) =>
                                                setResetOtp(
                                                    e.target.value
                                                        .replace(/\D/g, "")
                                                        .slice(0, 6),
                                                )
                                            }
                                            required
                                        />
                                        <input
                                            type="password"
                                            autoComplete="new-password"
                                            placeholder="New password (minimum 8 characters)"
                                            value={newPassword}
                                            onChange={(e) =>
                                                setNewPassword(e.target.value)
                                            }
                                            minLength={8}
                                            required
                                        />
                                        <input
                                            type="password"
                                            autoComplete="new-password"
                                            placeholder="Confirm new password"
                                            value={newPasswordConfirmation}
                                            onChange={(e) =>
                                                setNewPasswordConfirmation(
                                                    e.target.value,
                                                )
                                            }
                                            minLength={8}
                                            required
                                        />
                                        <button
                                            disabled={
                                                busy || resetOtp.length !== 6
                                            }
                                        >
                                            Reset password
                                        </button>
                                    </form>
                                )}
                            </>
                        ) : (
                            <form
                                className="rn-account-form"
                                onSubmit={emailSubmit}
                            >
                                <input
                                    type="email"
                                    autoComplete="email"
                                    placeholder="Email address"
                                    value={email}
                                    onChange={(e) => setEmail(e.target.value)}
                                    required
                                />
                                <input
                                    type="password"
                                    autoComplete={
                                        mode === "register"
                                            ? "new-password"
                                            : "current-password"
                                    }
                                    placeholder="Password (minimum 8 characters)"
                                    value={password}
                                    onChange={(e) =>
                                        setPassword(e.target.value)
                                    }
                                    minLength={8}
                                    required
                                />
                                <button disabled={busy}>
                                    {mode === "register"
                                        ? "Create account"
                                        : "Sign in with email"}
                                </button>
                            </form>
                        )}
                        {mode === "login" && (
                            <div className="rn-account-links">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setMode("forgot");
                                        setResetCodeSent(false);
                                    }}
                                >
                                    Forgot password?
                                </button>
                            </div>
                        )}
                        {mode === "forgot" && (
                            <div className="rn-account-links">
                                <button
                                    type="button"
                                    onClick={() => {
                                        setMode("login");
                                        setResetCodeSent(false);
                                    }}
                                >
                                    Back to sign in
                                </button>
                            </div>
                        )}
                        {emailOtpPending && (
                            <form
                                className="rn-account-row"
                                onSubmit={verifyEmailOtp}
                            >
                                <input
                                    aria-label="Email verification code"
                                    value={emailOtp}
                                    onChange={(e) =>
                                        setEmailOtp(
                                            e.target.value
                                                .replace(/\\D/g, "")
                                                .slice(0, 6),
                                        )
                                    }
                                    inputMode="numeric"
                                    placeholder="6-digit email code"
                                    required
                                />
                                <button
                                    disabled={busy || emailOtp.length !== 6}
                                >
                                    Verify email
                                </button>
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={resendEmailOtp}
                                >
                                    Resend code
                                </button>
                            </form>
                        )}
                        <div className="rn-account-links">
                            <button
                                type="button"
                                onClick={() =>
                                    setMode(
                                        mode === "register"
                                            ? "login"
                                            : "register",
                                    )
                                }
                            >
                                {mode === "register"
                                    ? "Already have an account? Sign in"
                                    : "New to Auran? Create account"}
                            </button>
                        </div>
                        <div className="rn-account-or">
                            <span>OR CONTINUE WITH MOBILE</span>
                        </div>
                        <form className="rn-account-row" onSubmit={sendOtp}>
                            <input
                                aria-label="Mobile number"
                                value={mobile}
                                onChange={(e) =>
                                    setMobile(
                                        e.target.value
                                            .replace(/\D/g, "")
                                            .slice(0, 10),
                                    )
                                }
                                inputMode="numeric"
                                placeholder="10-digit mobile number"
                                required
                            />
                            <button disabled={busy || mobile.length !== 10}>
                                Get OTP
                            </button>
                        </form>
                        {otpSent && (
                            <form className="rn-account-row" onSubmit={verify}>
                                <input
                                    aria-label="Demo OTP"
                                    value={otp}
                                    onChange={(e) =>
                                        setOtp(
                                            e.target.value
                                                .replace(/\D/g, "")
                                                .slice(0, 6),
                                        )
                                    }
                                    inputMode="numeric"
                                    placeholder="Enter OTP"
                                    required
                                />
                                <button disabled={busy || otp.length !== 6}>
                                    Verify
                                </button>
                            </form>
                        )}
                        <small>
                            Mobile demo only: use OTP 123456. No SMS is sent.
                        </small>
                    </section>
                </>
            )}
            {account.needs_profile && (
                <section className="rn-account-panel">
                    <h2>Create your account</h2>
                    <p>
                        Your mobile is verified. Add your name to finish setting
                        up your account.
                    </p>
                    <form onSubmit={createAccount} className="rn-account-form">
                        <input
                            placeholder="Full name"
                            value={profile.name}
                            onChange={(e) =>
                                setProfile({ ...profile, name: e.target.value })
                            }
                            required
                        />
                        <input
                            type="email"
                            placeholder="Email (optional)"
                            value={profile.email}
                            onChange={(e) =>
                                setProfile({
                                    ...profile,
                                    email: e.target.value,
                                })
                            }
                        />
                        <button disabled={busy}>Create account</button>
                    </form>
                </section>
            )}
            {account.authenticated && (
                <>
                    <div className="auran-account-layout">
                        <aside
                            className="auran-account-sidebar"
                            aria-label="Account navigation"
                        >
                            <span className="auran-account-sidebar-title">
                                MY ACCOUNT
                            </span>
                            <a href="#account-overview">Overview</a>
                            <a href="#account-profile">Personal details</a>
                            <a href="#account-addresses">Saved addresses</a>
                            <a href="#account-orders">My orders</a>
                            <a href="#wishlist">
                                My wishlist <span>{wishlist.length}</span>
                            </a>
                            <button
                                type="button"
                                onClick={logout}
                                disabled={busy}
                            >
                                Sign out
                            </button>
                        </aside>
                        <div className="auran-account-content">
                            <section
                                id="account-overview"
                                className="rn-account-welcome"
                            >
                                <div>
                                    <span className="rn-eyebrow">
                                        WELCOME BACK
                                    </span>
                                    <h2>{account.customer.name}</h2>
                                    <p>
                                        {account.customer.mobile}{" "}
                                        {account.customer.email
                                            ? `· ${account.customer.email}`
                                            : ""}
                                    </p>
                                </div>
                                <button
                                    className="rn-account-logout"
                                    onClick={logout}
                                    disabled={busy}
                                >
                                    Sign out
                                </button>
                            </section>
                            <section
                                id="account-profile"
                                className="rn-account-panel"
                            >
                                <h2>Personal details</h2>
                                <form
                                    className="rn-account-form"
                                    onSubmit={saveProfile}
                                >
                                    <input
                                        placeholder="Full name"
                                        value={profileEdit.name}
                                        onChange={(e) =>
                                            setProfileEdit({
                                                ...profileEdit,
                                                name: e.target.value,
                                            })
                                        }
                                        required
                                    />
                                    <input
                                        placeholder="10-digit mobile number"
                                        inputMode="numeric"
                                        value={profileEdit.mobile}
                                        onChange={(e) =>
                                            setProfileEdit({
                                                ...profileEdit,
                                                mobile: e.target.value
                                                    .replace(/\D/g, "")
                                                    .slice(0, 10),
                                            })
                                        }
                                        pattern="[6-9][0-9]{9}"
                                        maxLength={10}
                                        required
                                    />
                                    <input
                                        value={account.customer.email || ""}
                                        readOnly
                                        aria-label="Account email"
                                    />
                                    <small>
                                        Email is managed by your sign-in
                                        provider.
                                    </small>
                                    <button disabled={busy}>
                                        Save profile
                                    </button>
                                </form>
                            </section>
                            <section
                                id="account-addresses"
                                className="rn-account-panel"
                            >
                                <h2>Saved addresses</h2>
                                {account.addresses?.length ? (
                                    account.addresses.map((a) => (
                                        <article
                                            className="rn-account-address"
                                            key={a.id}
                                        >
                                            <strong>
                                                {a.name} · {a.mobile}
                                            </strong>
                                            <p>
                                                {a.add1} {a.add2} · {a.city},{" "}
                                                {a.state_id} {a.zip}
                                            </p>
                                            <div className="rn-account-links">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        editAddress(a)
                                                    }
                                                >
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        makeDefaultAddress(a.id)
                                                    }
                                                    disabled={
                                                        busy || a.is_default
                                                    }
                                                >
                                                    {" "}
                                                    {a.is_default
                                                        ? "Default address"
                                                        : "Set as default"}
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        removeAddress(a.id)
                                                    }
                                                    disabled={busy}
                                                >
                                                    Remove
                                                </button>
                                            </div>
                                        </article>
                                    ))
                                ) : (
                                    <p>No saved addresses yet.</p>
                                )}
                                <h3>
                                    {editingAddressId
                                        ? "Edit delivery address"
                                        : "Add a delivery address"}
                                </h3>
                                <form
                                    className="rn-account-form rn-account-address-form"
                                    onSubmit={saveAddress}
                                >
                                    {[
                                        ["name", "Full name"],
                                        ["mobile", "Mobile number"],
                                        ["email", "Email (optional)"],
                                        ["address1", "Address line 1"],
                                        ["address2", "Address line 2"],
                                        ["city", "City"],
                                        ["state", "State"],
                                        ["pincode", "PIN code"],
                                    ].map(([key, label]) => (
                                        <input
                                            key={key}
                                            placeholder={label}
                                            value={address[key]}
                                            onChange={(e) =>
                                                setAddress({
                                                    ...address,
                                                    [key]:
                                                        key === "mobile" ||
                                                        key === "pincode"
                                                            ? e.target.value
                                                                  .replace(
                                                                      /\D/g,
                                                                      "",
                                                                  )
                                                                  .slice(
                                                                      0,
                                                                      key ===
                                                                          "mobile"
                                                                          ? 10
                                                                          : 6,
                                                                  )
                                                            : e.target.value,
                                                })
                                            }
                                            required={
                                                !["email", "address2"].includes(
                                                    key,
                                                )
                                            }
                                        />
                                    ))}
                                    <button disabled={busy}>
                                        {editingAddressId
                                            ? "Update address"
                                            : "Save address"}
                                    </button>
                                    {editingAddressId && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setEditingAddressId(null);
                                                setAddress({
                                                    name: account.customer.name,
                                                    mobile: account.customer
                                                        .mobile,
                                                    email:
                                                        account.customer
                                                            .email || "",
                                                    address1: "",
                                                    address2: "",
                                                    city: "",
                                                    state: "",
                                                    pincode: "",
                                                });
                                            }}
                                        >
                                            Cancel edit
                                        </button>
                                    )}
                                </form>
                            </section>
                            <section
                                id="account-orders"
                                className="rn-account-panel"
                            >
                                <h2>Your orders</h2>
                                <form
                                    className="rn-account-row"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        setOrderPage(1);
                                        fetchOrderHistory(
                                            1,
                                            orderStatus,
                                            orderSearch,
                                        );
                                    }}
                                >
                                    <input
                                        aria-label="Search orders"
                                        placeholder="Search by order number"
                                        value={orderSearch}
                                        onChange={(e) =>
                                            setOrderSearch(e.target.value)
                                        }
                                    />
                                    <button
                                        type="submit"
                                        disabled={ordersLoading}
                                    >
                                        Search
                                    </button>
                                </form>
                                <div
                                    className="rn-account-links auran-order-filters"
                                    role="group"
                                    aria-label="Filter orders"
                                >
                                    {[
                                        ["all", "All"],
                                        ["pending", "Pending"],
                                        ["processing", "Processing"],
                                        ["delivered", "Delivered"],
                                        ["cancelled", "Cancelled"],
                                    ].map(([value, label]) => (
                                        <button
                                            type="button"
                                            key={value}
                                            aria-pressed={orderStatus === value}
                                            className={
                                                orderStatus === value
                                                    ? "is-active"
                                                    : ""
                                            }
                                            onClick={() => {
                                                setOrderStatus(value);
                                                setOrderPage(1);
                                                fetchOrderHistory(
                                                    1,
                                                    value,
                                                    orderSearch,
                                                );
                                            }}
                                        >
                                            {label}
                                        </button>
                                    ))}
                                </div>
                                <p className="auran-order-result-count">
                                    {orderHistory.total}{" "}
                                    {orderHistory.total === 1
                                        ? "order"
                                        : "orders"}
                                </p>
                                {ordersLoading && (
                                    <p className="rn-order-loading">
                                        Loading orders…
                                    </p>
                                )}
                                {!ordersLoading && orderHistory.data.length
                                    ? orderHistory.data.map((o) => (
                                          <React.Fragment key={o.id}>
                                              <article className="rn-account-order">
                                                  <div>
                                                      <strong>
                                                          {o.order_id}
                                                      </strong>
                                                      <small>
                                                          {new Date(
                                                              o.date,
                                                          ).toLocaleDateString(
                                                              "en-IN",
                                                          )}{" "}
                                                          ·{" "}
                                                          {o.paymode ||
                                                              "Payment pending"}
                                                      </small>
                                                  </div>
                                                  <div>
                                                      <strong>
                                                          {money(
                                                              Number(o.amt) -
                                                                  Number(
                                                                      o.discount ||
                                                                          0,
                                                                  ) +
                                                                  Number(
                                                                      o.shipping,
                                                                  ) +
                                                                  Number(o.gst),
                                                          )}
                                                      </strong>
                                                      <small>
                                                          {o.status2 ||
                                                              "Processing"}
                                                      </small>
                                                      <button
                                                          type="button"
                                                          className="rn-order-view-btn"
                                                          onClick={() =>
                                                              viewOrder(o.id)
                                                          }
                                                          disabled={
                                                              orderLoading
                                                          }
                                                      >
                                                          View details
                                                      </button>
                                                  </div>
                                              </article>
                                              {orderLoading &&
                                                  String(loadingOrderId) ===
                                                      String(o.id) && (
                                                      <p className="rn-order-loading">
                                                          Loading order details…
                                                      </p>
                                                  )}
                                              {selectedOrder &&
                                                  String(selectedOrder.id) ===
                                                      String(o.id) && (
                                                      <div
                                                          className="rn-order-detail"
                                                          aria-live="polite"
                                                      >
                                                          <div className="rn-order-detail-head">
                                                              <div>
                                                                  <span className="rn-eyebrow">
                                                                      ORDER
                                                                      DETAILS
                                                                  </span>
                                                                  <h3>
                                                                      {
                                                                          selectedOrder.order_id
                                                                      }
                                                                  </h3>
                                                                  <small>
                                                                      {selectedOrder.date
                                                                          ? new Date(
                                                                                selectedOrder.date,
                                                                            ).toLocaleString(
                                                                                "en-IN",
                                                                            )
                                                                          : ""}
                                                                  </small>
                                                              </div>
                                                              <button
                                                                  type="button"
                                                                  className="rn-order-close"
                                                                  onClick={() => {
                                                                      setSelectedOrder(
                                                                          null,
                                                                      );
                                                                      setReorderFeedback(
                                                                          "",
                                                                      );
                                                                  }}
                                                              >
                                                                  Close
                                                              </button>
                                                          </div>
                                                          <div className="rn-order-status">
                                                              <span>
                                                                  Current order
                                                                  status
                                                              </span>
                                                              <strong>
                                                                  {
                                                                      selectedOrder.status_label
                                                                  }
                                                              </strong>
                                                          </div>
                                                          <div
                                                              className="auran-order-timeline"
                                                              aria-label="Order progress"
                                                          >
                                                              {(
                                                                  selectedOrder.timeline ||
                                                                  []
                                                              ).map((step) => (
                                                                  <div
                                                                      className={`auran-timeline-step${step.done ? " is-done" : ""}`}
                                                                      key={
                                                                          step.key
                                                                      }
                                                                  >
                                                                      <span className="auran-timeline-dot" />
                                                                      <div>
                                                                          <strong>
                                                                              {
                                                                                  step.label
                                                                              }
                                                                          </strong>
                                                                          {step.date && (
                                                                              <small>
                                                                                  {new Date(
                                                                                      step.date,
                                                                                  ).toLocaleString(
                                                                                      "en-IN",
                                                                                  )}
                                                                              </small>
                                                                          )}
                                                                      </div>
                                                                  </div>
                                                              ))}
                                                          </div>
                                                          {selectedOrder
                                                              .tracking
                                                              ?.number ? (
                                                              <div className="auran-tracking-panel">
                                                                  <div>
                                                                      <span className="rn-eyebrow">
                                                                          SHIPMENT
                                                                          TRACKING
                                                                      </span>
                                                                      <h4>
                                                                          {selectedOrder
                                                                              .tracking
                                                                              .courier ||
                                                                              "Courier partner"}
                                                                      </h4>
                                                                      <p>
                                                                          Tracking
                                                                          number:{" "}
                                                                          <strong>
                                                                              {
                                                                                  selectedOrder
                                                                                      .tracking
                                                                                      .number
                                                                              }
                                                                          </strong>
                                                                      </p>
                                                                      {selectedOrder
                                                                          .tracking
                                                                          .shipped_at && (
                                                                          <small>
                                                                              Shipped
                                                                              on{" "}
                                                                              {new Date(
                                                                                  selectedOrder
                                                                                      .tracking
                                                                                      .shipped_at,
                                                                              ).toLocaleDateString(
                                                                                  "en-IN",
                                                                              )}
                                                                          </small>
                                                                      )}
                                                                  </div>
                                                                  {selectedOrder
                                                                      .tracking
                                                                      .url && (
                                                                      <a
                                                                          href={
                                                                              selectedOrder
                                                                                  .tracking
                                                                                  .url
                                                                          }
                                                                          target="_blank"
                                                                          rel="noopener noreferrer"
                                                                      >
                                                                          Track
                                                                          shipment
                                                                          ↗
                                                                      </a>
                                                                  )}
                                                              </div>
                                                          ) : !selectedOrder.is_cancelled &&
                                                            Number(
                                                                selectedOrder.status,
                                                            ) >= 3 ? (
                                                              <p className="auran-tracking-pending">
                                                                  Your shipment
                                                                  tracking
                                                                  details will
                                                                  appear here
                                                                  once they are
                                                                  available.
                                                              </p>
                                                          ) : null}
                                                          {selectedOrder.is_cancelled && (
                                                              <p className="auran-cancelled-note">
                                                                  This order was
                                                                  cancelled.{" "}
                                                                  {selectedOrder
                                                                      .cancellation
                                                                      ?.refund_status ===
                                                                  "pending"
                                                                      ? "Online payment refund is pending processing."
                                                                      : ""}
                                                              </p>
                                                          )}
                                                          <div className="rn-order-items-heading">
                                                              <h4>
                                                                  Items ordered
                                                              </h4>
                                                              {selectedOrder
                                                                  .items
                                                                  ?.length >
                                                                  0 && (
                                                                  <button
                                                                      type="button"
                                                                      className="rn-order-view-btn"
                                                                      onClick={() =>
                                                                          reorderOrder(
                                                                              selectedOrder,
                                                                          )
                                                                      }
                                                                      disabled={
                                                                          busy
                                                                      }
                                                                  >
                                                                      {" "}
                                                                      {busy
                                                                          ? "Adding…"
                                                                          : "Reorder items"}{" "}
                                                                  </button>
                                                              )}
                                                          </div>
                                                          {reorderFeedback && (
                                                              <div
                                                                  className="rn-checkout-alert rn-checkout-error"
                                                                  role="alert"
                                                                  aria-live="assertive"
                                                              >
                                                                  {
                                                                      reorderFeedback
                                                                  }
                                                              </div>
                                                          )}
                                                          {selectedOrder.items
                                                              ?.length ? (
                                                              selectedOrder.items.map(
                                                                  (item) => (
                                                                      <div
                                                                          className="rn-order-line"
                                                                          key={
                                                                              item.id
                                                                          }
                                                                      >
                                                                          {item.image ? (
                                                                              <img
                                                                                  src={
                                                                                      item.image
                                                                                  }
                                                                                  alt={
                                                                                      item.product_name ||
                                                                                      "Jewellery"
                                                                                  }
                                                                              />
                                                                          ) : (
                                                                              <div className="rn-order-line-placeholder">
                                                                                  A
                                                                              </div>
                                                                          )}
                                                                          <div className="rn-order-line-info">
                                                                              <strong>
                                                                                  {item.product_name ||
                                                                                      "Product"}
                                                                              </strong>
                                                                              {item.variant_label && (
                                                                                  <small>
                                                                                      {
                                                                                          item.variant_label
                                                                                      }
                                                                                  </small>
                                                                              )}
                                                                              <small>
                                                                                  Qty:{" "}
                                                                                  {
                                                                                      item.quantity
                                                                                  }{" "}
                                                                                  ×{" "}
                                                                                  {money(
                                                                                      item.unit_price,
                                                                                  )}
                                                                              </small>
                                                                          </div>
                                                                          <strong>
                                                                              {money(
                                                                                  item.line_total,
                                                                              )}
                                                                          </strong>
                                                                      </div>
                                                                  ),
                                                              )
                                                          ) : (
                                                              <p>
                                                                  Order items
                                                                  are
                                                                  unavailable.
                                                              </p>
                                                          )}
                                                          <div className="rn-order-totals">
                                                              <div>
                                                                  <span>
                                                                      Subtotal
                                                                  </span>
                                                                  <strong>
                                                                      {money(
                                                                          selectedOrder.subtotal,
                                                                      )}
                                                                  </strong>
                                                              </div>
                                                              <div>
                                                                  <span>
                                                                      Shipping
                                                                  </span>
                                                                  <strong>
                                                                      {money(
                                                                          selectedOrder.shipping,
                                                                      )}
                                                                  </strong>
                                                              </div>
                                                              {Number(
                                                                  selectedOrder.discount ||
                                                                      0,
                                                              ) > 0 && (
                                                                  <div>
                                                                      <span>
                                                                          Coupon{" "}
                                                                          {selectedOrder.coupon_code
                                                                              ? `(${selectedOrder.coupon_code})`
                                                                              : "discount"}
                                                                      </span>
                                                                      <strong>
                                                                          -
                                                                          {money(
                                                                              selectedOrder.discount,
                                                                          )}
                                                                      </strong>
                                                                  </div>
                                                              )}
                                                              <div>
                                                                  <span>
                                                                      Tax
                                                                  </span>
                                                                  <strong>
                                                                      {money(
                                                                          selectedOrder.tax,
                                                                      )}
                                                                  </strong>
                                                              </div>
                                                              <div className="rn-order-grand-total">
                                                                  <span>
                                                                      Total
                                                                  </span>
                                                                  <strong>
                                                                      {money(
                                                                          selectedOrder.total,
                                                                      )}
                                                                  </strong>
                                                              </div>
                                                          </div>
                                                          <div className="rn-order-bottom-grid">
                                                              <div>
                                                                  <h4>
                                                                      Payment
                                                                  </h4>
                                                                  <p>
                                                                      {
                                                                          selectedOrder.payment_method
                                                                      }
                                                                  </p>
                                                                  {selectedOrder.payment_reference && (
                                                                      <small>
                                                                          Reference:{" "}
                                                                          {
                                                                              selectedOrder.payment_reference
                                                                          }
                                                                      </small>
                                                                  )}
                                                              </div>
                                                              <div>
                                                                  <h4>
                                                                      Delivery
                                                                      address
                                                                  </h4>
                                                                  <p>
                                                                      <strong>
                                                                          {
                                                                              selectedOrder
                                                                                  .address
                                                                                  ?.name
                                                                          }
                                                                      </strong>
                                                                      <br />
                                                                      {
                                                                          selectedOrder
                                                                              .address
                                                                              ?.mobile
                                                                      }
                                                                      <br />
                                                                      {[
                                                                          selectedOrder
                                                                              .address
                                                                              ?.address1,
                                                                          selectedOrder
                                                                              .address
                                                                              ?.address2,
                                                                          selectedOrder
                                                                              .address
                                                                              ?.city,
                                                                          selectedOrder
                                                                              .address
                                                                              ?.state,
                                                                          selectedOrder
                                                                              .address
                                                                              ?.pincode,
                                                                          selectedOrder
                                                                              .address
                                                                              ?.country,
                                                                      ]
                                                                          .filter(
                                                                              Boolean,
                                                                          )
                                                                          .join(
                                                                              ", ",
                                                                          )}
                                                                  </p>
                                                              </div>
                                                          </div>
                                                          {!selectedOrder.is_cancelled &&
                                                              Number(
                                                                  selectedOrder.status,
                                                              ) === 1 && (
                                                                  <div className="auran-cancel-order-wrap">
                                                                      <button
                                                                          type="button"
                                                                          className="auran-cancel-order-btn"
                                                                          disabled={
                                                                              busy
                                                                          }
                                                                          onClick={() =>
                                                                              cancelOrder(
                                                                                  selectedOrder.id,
                                                                              )
                                                                          }
                                                                      >
                                                                          Cancel
                                                                          this
                                                                          order
                                                                      </button>
                                                                      <small>
                                                                          Cancellation
                                                                          is
                                                                          available
                                                                          before
                                                                          the
                                                                          order
                                                                          is
                                                                          accepted
                                                                          for
                                                                          processing.
                                                                      </small>
                                                                  </div>
                                                              )}
                                                      </div>
                                                  )}
                                          </React.Fragment>
                                      ))
                                    : !ordersLoading && (
                                          <p>
                                              {orderSearch.trim() ||
                                              orderStatus !== "all"
                                                  ? "No orders match your search or selected filter."
                                                  : "You haven't placed any orders yet."}
                                          </p>
                                      )}
                                {orderHistory.last_page > 1 && (
                                    <div className="rn-account-links auran-order-pagination">
                                        <button
                                            type="button"
                                            disabled={
                                                ordersLoading || orderPage <= 1
                                            }
                                            onClick={() => {
                                                const p = orderPage - 1;
                                                setOrderPage(p);
                                                fetchOrderHistory(p);
                                            }}
                                        >
                                            Previous
                                        </button>
                                        <span>
                                            Page {orderHistory.current_page} of{" "}
                                            {orderHistory.last_page}
                                        </span>
                                        <button
                                            type="button"
                                            disabled={
                                                ordersLoading ||
                                                orderPage >=
                                                    orderHistory.last_page
                                            }
                                            onClick={() => {
                                                const p = orderPage + 1;
                                                setOrderPage(p);
                                                fetchOrderHistory(p);
                                            }}
                                        >
                                            Next
                                        </button>
                                    </div>
                                )}
                            </section>

                            <section
                                id="wishlist"
                                className="rn-account-panel auran-wishlist-panel"
                            >
                                <div className="auran-wishlist-heading">
                                    <div>
                                        <span className="rn-eyebrow">
                                            SAVED FOR LATER
                                        </span>
                                        <h2>
                                            My Wishlist{" "}
                                            <em>({wishlist.length})</em>
                                        </h2>
                                    </div>
                                    <a href="/shop">Continue shopping ↗</a>
                                </div>
                                {wishlist.length ? (
                                    <div className="auran-wishlist-grid">
                                        {wishlist.map((item) => (
                                            <article
                                                className="auran-wishlist-card"
                                                key={item.wishlist_id}
                                            >
                                                <a
                                                    className="auran-wishlist-image"
                                                    href={item.url}
                                                >
                                                    {item.image ? (
                                                        <img
                                                            src={item.image}
                                                            alt={item.name}
                                                        />
                                                    ) : (
                                                        <span>auran</span>
                                                    )}
                                                </a>
                                                <div className="auran-wishlist-copy">
                                                    <a
                                                        href={item.url}
                                                        className="auran-wishlist-name"
                                                    >
                                                        {item.name}
                                                    </a>
                                                    {item.variant_label && (
                                                        <small>
                                                            {item.variant_label}
                                                        </small>
                                                    )}
                                                    <strong>
                                                        {money(item.price)}
                                                    </strong>
                                                    {item.variant_id && (
                                                        <small
                                                            className={
                                                                Number(
                                                                    item.stock ||
                                                                        0,
                                                                ) > 0
                                                                    ? "auran-stock-ok"
                                                                    : "auran-stock-out"
                                                            }
                                                        >
                                                            {Number(
                                                                item.stock || 0,
                                                            ) > 0
                                                                ? `${item.stock} available`
                                                                : "Currently out of stock"}
                                                        </small>
                                                    )}
                                                    <div className="auran-wishlist-actions">
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                addWishlistItemToBag(
                                                                    item,
                                                                )
                                                            }
                                                            disabled={
                                                                busy ||
                                                                (item.variant_id &&
                                                                    Number(
                                                                        item.stock ||
                                                                            0,
                                                                    ) < 1)
                                                            }
                                                        >
                                                            {item.has_variants &&
                                                            !item.variant_id
                                                                ? "Choose options"
                                                                : "Add to bag"}
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="auran-wishlist-remove"
                                                            onClick={() =>
                                                                removeWishlistItem(
                                                                    item.wishlist_id,
                                                                )
                                                            }
                                                            disabled={busy}
                                                        >
                                                            Remove
                                                        </button>
                                                    </div>
                                                </div>
                                            </article>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="auran-wishlist-empty">
                                        <span>♡</span>
                                        <p>
                                            Your wishlist is waiting for a few
                                            favourites.
                                        </p>
                                        <a href="/shop">Explore jewellery</a>
                                    </div>
                                )}
                            </section>
                        </div>
                    </div>
                </>
            )}
        </main>
    );
}

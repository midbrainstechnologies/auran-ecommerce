import React, { useEffect, useMemo, useState } from "react";
import { useParams, Link } from "react-router-dom";
import axios from "axios";
import ProductCard, { money } from "../components/ProductCard";

const uniqueBy = (items, key) => [
    ...new Map(items.map((item) => [String(item[key]), item])).values(),
];

export default function ProductDetailPage() {
    const { productId } = useParams();
    const [data, setData] = useState(null);
    const [activeImage, setActiveImage] = useState(0);
    const [selectedSize, setSelectedSize] = useState("");
    const [selectedColor, setSelectedColor] = useState("");
    const [quantity, setQuantity] = useState(1);
    const [pincode, setPincode] = useState("");
    const [pincodeLoading, setPincodeLoading] = useState(false);
    const [pincodeResult, setPincodeResult] = useState(null);
    const [pincodeError, setPincodeError] = useState("");
    const [error, setError] = useState("");
    const [cartMessage, setCartMessage] = useState("");
    const [cartError, setCartError] = useState("");
    const [adding, setAdding] = useState(false);
    const [savingWishlist, setSavingWishlist] = useState(false);
    const [wishlistMessage, setWishlistMessage] = useState("");
    const [recentlyViewed, setRecentlyViewed] = useState([]);
    const [reviewRating, setReviewRating] = useState(5);
    const [reviewTitle, setReviewTitle] = useState("");
    const [reviewText, setReviewText] = useState("");
    const [reviewSubmitting, setReviewSubmitting] = useState(false);
    const [reviewMessage, setReviewMessage] = useState("");
    const [reviewError, setReviewError] = useState("");
    const [reviewPhotos, setReviewPhotos] = useState([]);
    const [reviewVideo, setReviewVideo] = useState(null);

    useEffect(() => {
        let active = true;
        setData(null);
        setError("");
        setActiveImage(0);
        setSelectedSize("");
        setSelectedColor("");
        setQuantity(1);
        axios
            .get(`/react-api/products/${productId}`, {
                headers: { Accept: "application/json" },
            })
            .then(async ({ data }) => {
                if (!active) return;
                setData(data);

                // Keep a small, browser-local history. Guests and signed-in
                // customers get the same experience without creating accounts.
                const currentId = Number(data?.product?.id);
                let viewedIds = [];
                try {
                    const stored = JSON.parse(
                        localStorage.getItem("auran_recently_viewed") || "[]",
                    );
                    viewedIds = Array.isArray(stored)
                        ? stored
                              .map(Number)
                              .filter((id) => Number.isInteger(id) && id > 0)
                        : [];
                } catch (_) {
                    viewedIds = [];
                }

                viewedIds = [
                    currentId,
                    ...viewedIds.filter((id) => id !== currentId),
                ].slice(0, 12);
                try {
                    localStorage.setItem(
                        "auran_recently_viewed",
                        JSON.stringify(viewedIds),
                    );
                } catch (_) {}

                const previousIds = viewedIds
                    .filter((id) => id !== currentId)
                    .slice(0, 5);
                if (previousIds.length) {
                    try {
                        const response = await axios.get(
                            "/react-api/recently-viewed",
                            {
                                params: { ids: previousIds },
                                paramsSerializer: (params) =>
                                    params.ids
                                        .map(
                                            (id) =>
                                                `ids[]=${encodeURIComponent(id)}`,
                                        )
                                        .join("&"),
                                headers: { Accept: "application/json" },
                            },
                        );
                        if (active)
                            setRecentlyViewed(response.data.products || []);
                    } catch (_) {
                        if (active) setRecentlyViewed([]);
                    }
                } else if (active) {
                    setRecentlyViewed([]);
                }
            })
            .catch(() => {
                if (active)
                    setError(
                        "This product could not be found or is no longer available.",
                    );
            });
        return () => {
            active = false;
        };
    }, [productId]);

    const product = data?.product;
    const variants = product?.variants || [];
    const availableVariants = useMemo(
        () => variants.filter((v) => v.available),
        [variants],
    );
    const sizeOptions = useMemo(
        () =>
            uniqueBy(
                variants.filter(
                    (v) =>
                        v.size_id &&
                        v.size_label &&
                        !/^free size$/i.test(v.size_label),
                ),
                "size_id",
            ),
        [variants],
    );
    const colorOptions = useMemo(
        () =>
            uniqueBy(
                variants.filter((v) => v.color_id && v.color_label),
                "color_id",
            ),
        [variants],
    );
    const needsVariant = Boolean(product?.has_variants);

    useEffect(() => {
        if (!availableVariants.length) return;
        const first = availableVariants[0];
        setSelectedSize(sizeOptions.length ? String(first.size_id || "") : "");
        setSelectedColor(
            colorOptions.length ? String(first.color_id || "") : "",
        );
    }, [productId, data]);

    const selectedVariant = useMemo(() => {
        if (!needsVariant) return null;
        return (
            variants.find(
                (v) =>
                    (!sizeOptions.length ||
                        String(v.size_id || "") === selectedSize) &&
                    (!colorOptions.length ||
                        String(v.color_id || "") === selectedColor),
            ) || null
        );
    }, [
        variants,
        needsVariant,
        sizeOptions.length,
        colorOptions.length,
        selectedSize,
        selectedColor,
    ]);

    const currentPrice =
        selectedVariant?.price > 0 ? selectedVariant.price : product?.price;
    const currentMrp =
        selectedVariant?.mrp > 0 ? selectedVariant.mrp : product?.mrp;
    const save = currentMrp > currentPrice ? currentMrp - currentPrice : 0;
    const availableForSelection = needsVariant
        ? Number(selectedVariant?.stock || 0)
        : 10;
    const maxQuantity = Math.min(10, availableForSelection);
    const csrf =
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute("content") || "";

    const checkPincode = async () => {
        setPincodeError("");
        setPincodeResult(null);

        if (!/^[0-9]{6}$/.test(pincode)) {
            setPincodeError("Please enter a valid 6-digit PIN code.");
            return;
        }

        setPincodeLoading(true);

        try {
            const { data: response } = await axios.post(
                "/react-api/pincode-check",
                {
                    pincode,
                },
                {
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": csrf,
                    },
                },
            );

            setPincodeResult(response.data);
        } catch (requestError) {
            setPincodeError(
                requestError.response?.data?.message ||
                    "Unable to check delivery availability. Please try again.",
            );
        } finally {
            setPincodeLoading(false);
        }
    };

    useEffect(() => {
        setQuantity(1);
        setCartError("");
        setCartMessage("");
    }, [selectedSize, selectedColor]);

    const saveToWishlist = async () => {
        if (savingWishlist) return;
        setSavingWishlist(true);
        setWishlistMessage("");
        try {
            const { data: result } = await axios.post(
                "/react-api/wishlist",
                {
                    product_id: product.id,
                    stock_id: selectedVariant?.id || 0,
                },
                {
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": csrf,
                    },
                },
            );
            setWishlistMessage(result.message || "Added to your wishlist.");
            window.dispatchEvent(new CustomEvent("auran-wishlist-changed"));
        } catch (requestError) {
            if (requestError.response?.status === 401) {
                window.location.assign("/account");
                return;
            }
            setWishlistMessage(
                requestError.response?.data?.message ||
                    "Could not save this item. Please try again.",
            );
        } finally {
            setSavingWishlist(false);
        }
    };

    const submitReview = async (event) => {
        event.preventDefault();
        setReviewMessage("");
        setReviewError("");
        setReviewSubmitting(true);
        try {
            const form = new FormData();
            form.append("rating", reviewRating);
            form.append("title", reviewTitle);
            form.append("review", reviewText);
            reviewPhotos.forEach((file) => form.append("photos[]", file));
            if (reviewVideo) form.append("videos[]", reviewVideo);
            const { data: response } = await axios.post(
                `/react-api/products/${product.id}/reviews`,
                form,
                {
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": csrf,
                    },
                },
            );
            setReviewMessage(
                response.message ||
                    "Your review has been submitted for approval.",
            );
            setReviewTitle("");
            setReviewText("");
            setReviewPhotos([]);
            setReviewVideo(null);
            setData((current) => ({
                ...current,
                reviews: {
                    ...current.reviews,
                    can_review: false,
                    review_status: "pending",
                },
            }));
        } catch (requestError) {
            if (requestError.response?.status === 401) {
                window.location.assign("/account");
                return;
            }
            setReviewError(
                requestError.response?.data?.message ||
                    "We could not submit your review. Please try again.",
            );
        } finally {
            setReviewSubmitting(false);
        }
    };

    const addToBag = async (event) => {
        event.preventDefault();
        setCartError("");
        setCartMessage("");
        if (needsVariant && !selectedVariant) {
            setCartError("Please choose an available size and colour.");
            return;
        }
        if (needsVariant && !selectedVariant.available) {
            setCartError(
                "Sorry, this combination is out of stock. Please choose another option.",
            );
            return;
        }
        if (quantity < 1 || quantity > maxQuantity) {
            setCartError(
                `Only ${maxQuantity} item(s) are currently available for this option.`,
            );
            return;
        }
        setAdding(true);
        try {
            const { data: cartData } = await axios.post(
                "/react-api/cart/items",
                {
                    product_id: product.id,
                    variant_id: selectedVariant?.id || null,
                    quantity,
                },
                {
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": csrf,
                    },
                },
            );
            window.dispatchEvent(
                new CustomEvent("auran-cart-changed", { detail: cartData }),
            );
            setCartMessage(cartData.message || "Added to your bag.");
        } catch (requestError) {
            setCartError(
                requestError.response?.data?.message ||
                    "We could not add this item. Please try again.",
            );
        } finally {
            setAdding(false);
        }
    };

    if (error)
        return (
            <main className="rn-detail-state">
                <h1>Product unavailable</h1>
                <p>{error}</p>
                <Link className="rn-button" to="/shop">
                    Back to the collection ↗
                </Link>
            </main>
        );
    if (!product)
        return (
            <main className="rn-detail-state">Loading product details…</main>
        );

    const images = product.images || [];
    const activeSrc = images[activeImage] || null;
    const variantReady = !needsVariant || Boolean(selectedVariant?.available);

    return (
        <>
            <div className="rn-product-breadcrumb">
                <Link to="/">Home</Link>
                <span>/</span>
                <Link to="/shop">Shop</Link>
                <span>/</span>
                <span>{product.name}</span>
            </div>
            <main className="rn-detail-main">
                <section className="rn-detail-layout">
                    <div className="rn-detail-gallery">
                        <div className="rn-detail-main-image">
                            {activeSrc ? (
                                <img src={activeSrc} alt={product.name} />
                            ) : (
                                <div className="rn-product-placeholder">
                                    <span>auran</span>
                                    <small>AURAN JEWELLERY</small>
                                </div>
                            )}
                        </div>
                        {images.length > 1 && (
                            <div
                                className="rn-detail-thumbnails"
                                aria-label="Product images"
                            >
                                {images.map((src, index) => (
                                    <button
                                        type="button"
                                        key={src}
                                        className={
                                            index === activeImage
                                                ? "is-active"
                                                : ""
                                        }
                                        onClick={() => setActiveImage(index)}
                                        aria-label={`View image ${index + 1}`}
                                    >
                                        <img src={src} alt="" />
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                    <div className="rn-detail-info">
                        {(() => {
                            const on = (v) =>
                                v === true || v === 1 || v === "1";
                            const tags = [
                                on(product.is_bestseller) && [
                                    "Bestseller",
                                    "bestseller",
                                ],
                                on(product.is_new) && ["New Arrival", "new"],
                                on(product.is_featured) && [
                                    "Featured",
                                    "featured",
                                ],
                            ].filter(Boolean);
                            return (
                                tags.length > 0 && (
                                    <div className="pm-detail-badges">
                                        {tags.map(([l, t]) => (
                                            <span
                                                key={l}
                                                className={`pm-badge is-${t}`}
                                            >
                                                {l}
                                            </span>
                                        ))}
                                    </div>
                                )
                            );
                        })()}
                        <div className="rn-eyebrow">
                            A THOUGHTFUL EVERYDAY ESSENTIAL
                        </div>
                        <h1>{product.name}</h1>
                        {Number(data.reviews?.count || 0) > 0 && (
                            <a
                                className="rn-detail-rating-link"
                                href="#reviews"
                            >
                                <span>
                                    {"★".repeat(
                                        Math.round(
                                            Number(data.reviews.average || 0),
                                        ),
                                    )}
                                    {"☆".repeat(
                                        5 -
                                            Math.round(
                                                Number(
                                                    data.reviews.average || 0,
                                                ),
                                            ),
                                    )}
                                </span>{" "}
                                {Number(data.reviews.average).toFixed(1)} ·{" "}
                                {data.reviews.count} reviews
                            </a>
                        )}
                        <div className="rn-detail-price">
                            <strong>{money(currentPrice)}</strong>
                            {save > 0 && (
                                <>
                                    <del>{money(currentMrp)}</del>
                                    <span>You save {money(save)}</span>
                                </>
                            )}
                        </div>
                        <div className="rn-detail-divider" />
                        <p className="rn-detail-intro">
                            {product.description?.trim() ||
                                "A thoughtful piece to treasure and wear your way. Explore the details and choose the option that works for you."}
                        </p>

                        <form onSubmit={addToBag} className="rn-purchase-form">
                            <input type="hidden" name="_token" value={csrf} />
                            <input
                                type="hidden"
                                name="product_id"
                                value={product.id}
                            />
                            {needsVariant && (
                                <input
                                    type="hidden"
                                    name="variant_id"
                                    value={selectedVariant?.id || ""}
                                />
                            )}

                            {sizeOptions.length > 0 && (
                                <fieldset className="rn-variant-field">
                                    <legend>Choose ring size</legend>
                                    <div className="rn-size-options">
                                        {sizeOptions.map((option) => (
                                            <button
                                                key={option.size_id}
                                                type="button"
                                                className={
                                                    selectedSize ===
                                                    String(option.size_id)
                                                        ? "is-selected"
                                                        : ""
                                                }
                                                onClick={() =>
                                                    setSelectedSize(
                                                        String(option.size_id),
                                                    )
                                                }
                                            >
                                                {option.size_label}
                                            </button>
                                        ))}
                                    </div>
                                </fieldset>
                            )}

                            {colorOptions.length > 0 && (
                                <fieldset className="rn-variant-field">
                                    <legend>
                                        Choose metal / colour
                                        {selectedVariant?.color_label
                                            ? ` · ${selectedVariant.color_label}`
                                            : ""}
                                    </legend>
                                    <div className="rn-metal-options">
                                        {colorOptions.map((option) => (
                                            <button
                                                key={option.color_id}
                                                type="button"
                                                className={
                                                    selectedColor ===
                                                    String(option.color_id)
                                                        ? "is-selected"
                                                        : ""
                                                }
                                                onClick={() =>
                                                    setSelectedColor(
                                                        String(option.color_id),
                                                    )
                                                }
                                                aria-label={option.color_label}
                                                title={option.color_label}
                                            >
                                                <span
                                                    style={{
                                                        backgroundColor:
                                                            option.color_code ||
                                                            "#c9a29d",
                                                    }}
                                                />
                                                <small>
                                                    {option.color_label}
                                                </small>
                                            </button>
                                        ))}
                                    </div>
                                </fieldset>
                            )}

                            {needsVariant && selectedVariant && (
                                <p
                                    className={`rn-variant-stock ${selectedVariant.available ? "is-available" : "is-unavailable"}`}
                                >
                                    {selectedVariant.available
                                        ? `${selectedVariant.stock} available`
                                        : "This combination is currently out of stock."}
                                </p>
                            )}
                            {needsVariant && !selectedVariant && (
                                <p className="rn-variant-stock is-unavailable">
                                    Please choose an available combination.
                                </p>
                            )}

                            {(cartError || cartMessage) && (
                                <p
                                    className={`rn-stock-feedback ${cartError ? "is-error" : "is-success"}`}
                                    role={cartError ? "alert" : "status"}
                                >
                                    {cartError || cartMessage}
                                </p>
                            )}
                            <div className="rn-detail-field">
                                <label htmlFor="rn-quantity">Quantity</label>
                                <div className="rn-quantity-control">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setQuantity((q) =>
                                                Math.max(1, q - 1),
                                            )
                                        }
                                        aria-label="Decrease quantity"
                                    >
                                        −
                                    </button>
                                    <input
                                        id="rn-quantity"
                                        name="quantity"
                                        type="number"
                                        min="1"
                                        max={Math.max(1, maxQuantity)}
                                        value={quantity}
                                        onChange={(e) => {
                                            setQuantity(
                                                e.target.value === ""
                                                    ? 1
                                                    : Number(e.target.value),
                                            );
                                            setCartError("");
                                            setCartMessage("");
                                        }}
                                    />
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setQuantity((q) =>
                                                Math.min(maxQuantity, q + 1),
                                            )
                                        }
                                        aria-label="Increase quantity"
                                    >
                                        +
                                    </button>
                                </div>
                                <div className="rn-pincode-check">
                                    <label htmlFor="rn-pincode">
                                        Check delivery availability
                                    </label>

                                    <div style={{ display: "flex", gap: 8 }}>
                                        <input
                                            id="rn-pincode"
                                            type="text"
                                            inputMode="numeric"
                                            maxLength={6}
                                            placeholder="Enter 6-digit PIN code"
                                            value={pincode}
                                            onChange={(e) => {
                                                setPincode(
                                                    e.target.value
                                                        .replace(/\D/g, "")
                                                        .slice(0, 6),
                                                );
                                                setPincodeResult(null);
                                                setPincodeError("");
                                            }}
                                        />

                                        <button
                                            type="button"
                                            onClick={checkPincode}
                                            disabled={pincodeLoading}
                                        >
                                            {pincodeLoading
                                                ? "Checking..."
                                                : "Check"}
                                        </button>
                                    </div>

                                    {pincodeError && (
                                        <p
                                            className="rn-stock-feedback is-error"
                                            role="alert"
                                        >
                                            {pincodeError}
                                        </p>
                                    )}

                                    {pincodeResult && (
                                        <p
                                            className={`rn-stock-feedback ${pincodeResult.serviceable ? "is-success" : "is-error"}`}
                                            role="status"
                                        >
                                            {pincodeResult.serviceable
                                                ? `Delivery available in ${pincodeResult.city}, ${pincodeResult.state}. Estimated delivery: ${pincodeResult.eta_days} days. COD available.`
                                                : "Sorry, delivery is not available at this PIN code."}
                                        </p>
                                    )}
                                </div>
                            </div>
                            <button
                                className="rn-add-to-bag"
                                type="submit"
                                disabled={
                                    adding ||
                                    !variantReady ||
                                    (needsVariant && !selectedVariant) ||
                                    maxQuantity < 1 ||
                                    quantity < 1 ||
                                    quantity > maxQuantity
                                }
                            >
                                {adding
                                    ? "Adding…"
                                    : needsVariant && !availableVariants.length
                                      ? "Out of stock"
                                      : "Add to bag"}{" "}
                                <span>↗</span>
                            </button>
                            <button
                                type="button"
                                className="auran-detail-wishlist"
                                onClick={saveToWishlist}
                                disabled={savingWishlist}
                            >
                                {savingWishlist
                                    ? "Saving…"
                                    : "♡  Save to wishlist"}
                            </button>
                            {wishlistMessage && (
                                <p
                                    className="auran-wishlist-inline-feedback"
                                    role="status"
                                >
                                    {wishlistMessage}
                                </p>
                            )}
                        </form>
                        <p className="rn-cart-note">
                            Your selected size and finish are checked against
                            live stock when you add an item.
                        </p>
                        <div className="rn-detail-perks">
                            <div>
                                <span>01</span>
                                <p>Thoughtfully selected essentials</p>
                            </div>
                            <div>
                                <span>02</span>
                                <p>Secure checkout experience</p>
                            </div>
                            <div>
                                <span>03</span>
                                <p>Support when you need it</p>
                            </div>
                        </div>
                    </div>
                </section>

                {Array.isArray(product.specifications) &&
                    product.specifications.length > 0 && (
                        <section
                            className="rn-product-specifications"
                            aria-labelledby="rn-specifications-title"
                        >
                            <div className="rn-specifications-heading">
                                <div className="rn-eyebrow">THE DETAILS</div>
                                <h2 id="rn-specifications-title">
                                    Product specifications
                                </h2>
                            </div>
                            <dl className="rn-specifications-grid">
                                {product.specifications.map((spec, index) => (
                                    <div
                                        className="rn-specification-item"
                                        key={`${spec.key}-${index}`}
                                    >
                                        <dt>{spec.key}</dt>
                                        <dd>{spec.value}</dd>
                                    </div>
                                ))}
                            </dl>
                        </section>
                    )}

                <section className="rn-product-reviews" id="reviews">
                    <div className="rn-eyebrow">CUSTOMER FEEDBACK</div>
                    <h2>
                        Reviews & <em>ratings.</em>
                    </h2>
                    <div className="rn-review-summary">
                        <strong>
                            {Number(data.reviews?.average || 0).toFixed(1)}
                        </strong>
                        <span>
                            <b>
                                {"★".repeat(
                                    Math.round(
                                        Number(data.reviews?.average || 0),
                                    ),
                                )}
                                {"☆".repeat(
                                    5 -
                                        Math.round(
                                            Number(data.reviews?.average || 0),
                                        ),
                                )}
                            </b>
                            <small>
                                {data.reviews?.count || 0} verified{" "}
                                {Number(data.reviews?.count || 0) === 1
                                    ? "review"
                                    : "reviews"}
                            </small>
                        </span>
                    </div>
                    {data.reviews?.items?.length ? (
                        <div className="rn-review-list">
                            {data.reviews.items.map((review) => (
                                <article
                                    className="rn-review-card"
                                    key={review.id}
                                >
                                    <div className="rn-review-card-top">
                                        <strong>{review.customer_name}</strong>
                                        <span>
                                            {"★".repeat(review.rating)}
                                            {"☆".repeat(5 - review.rating)}
                                        </span>
                                    </div>
                                    {review.title && <h3>{review.title}</h3>}
                                    <p>{review.review}</p>
                                    {review.media?.length > 0 && (
                                        <div
                                            className="rn-review-media"
                                            style={{
                                                display: "flex",
                                                gap: 10,
                                                flexWrap: "wrap",
                                                margin: "12px 0",
                                            }}
                                        >
                                            {review.media.map((media, index) =>
                                                media.type === "image" ? (
                                                    <a
                                                        href={media.url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        key={`${review.id}-${index}`}
                                                    >
                                                        <img
                                                            src={media.url}
                                                            alt="Customer review"
                                                            loading="lazy"
                                                            style={{
                                                                width: 110,
                                                                height: 110,
                                                                objectFit:
                                                                    "cover",
                                                                borderRadius: 8,
                                                            }}
                                                        />
                                                    </a>
                                                ) : (
                                                    <video
                                                        key={`${review.id}-${index}`}
                                                        controls
                                                        preload="metadata"
                                                        style={{
                                                            width: 220,
                                                            maxHeight: 150,
                                                            borderRadius: 8,
                                                        }}
                                                    >
                                                        <source
                                                            src={media.url}
                                                        />
                                                    </video>
                                                ),
                                            )}
                                        </div>
                                    )}
                                    <small>
                                        {review.created_at
                                            ? new Date(
                                                  review.created_at,
                                              ).toLocaleDateString("en-IN")
                                            : ""}{" "}
                                        · Verified purchase
                                    </small>
                                </article>
                            ))}
                        </div>
                    ) : (
                        <p className="rn-review-empty">
                            No reviews yet. Be the first verified customer to
                            share your experience.
                        </p>
                    )}
                    {data.reviews?.can_review ? (
                        <form
                            className="rn-review-form"
                            onSubmit={submitReview}
                        >
                            <h3>Share your experience</h3>
                            <p>
                                Only customers with a delivered order containing
                                this product can submit a review.
                            </p>
                            <label>Your rating</label>
                            <div
                                className="rn-review-stars"
                                role="group"
                                aria-label="Choose a rating"
                            >
                                {[1, 2, 3, 4, 5].map((value) => (
                                    <button
                                        key={value}
                                        type="button"
                                        aria-label={`${value} stars`}
                                        aria-pressed={reviewRating === value}
                                        onClick={() => setReviewRating(value)}
                                    >
                                        {value <= reviewRating ? "★" : "☆"}
                                    </button>
                                ))}
                            </div>
                            <label htmlFor="rn-review-title">
                                Review title (optional)
                            </label>
                            <input
                                id="rn-review-title"
                                value={reviewTitle}
                                maxLength={120}
                                onChange={(e) => setReviewTitle(e.target.value)}
                                placeholder="Summarise your experience"
                            />
                            <label htmlFor="rn-review-text">Your review</label>
                            <textarea
                                id="rn-review-text"
                                required
                                minLength={10}
                                maxLength={3000}
                                rows={5}
                                value={reviewText}
                                onChange={(e) => setReviewText(e.target.value)}
                                placeholder="What did you like or notice about this product?"
                            />
                            <label htmlFor="rn-review-photos">
                                Add photos (up to 5, 5 MB each)
                            </label>
                            <input
                                id="rn-review-photos"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                                onChange={(e) => {
                                    const files = Array.from(
                                        e.target.files || [],
                                    );
                                    if (files.length > 5) {
                                        setReviewError(
                                            "Choose up to 5 photos.",
                                        );
                                        e.target.value = "";
                                        return;
                                    }
                                    if (
                                        files.some(
                                            (file) =>
                                                file.size > 5 * 1024 * 1024,
                                        )
                                    ) {
                                        setReviewError(
                                            "Each photo must be 5 MB or smaller.",
                                        );
                                        e.target.value = "";
                                        return;
                                    }
                                    setReviewPhotos(files);
                                    setReviewError("");
                                }}
                            />
                            <small>
                                {reviewPhotos.length} photo(s) selected
                            </small>
                            <label htmlFor="rn-review-video">
                                Add one video (MP4 or MOV, up to 30 MB)
                            </label>
                            <input
                                id="rn-review-video"
                                type="file"
                                accept="video/mp4,video/quicktime,.mp4,.mov"
                                onChange={(e) => {
                                    const file = e.target.files?.[0] || null;
                                    if (file && file.size > 30 * 1024 * 1024) {
                                        setReviewError(
                                            "Video must be 30 MB or smaller.",
                                        );
                                        e.target.value = "";
                                        return;
                                    }
                                    setReviewVideo(file);
                                    setReviewError("");
                                }}
                            />
                            {reviewVideo && <small>{reviewVideo.name}</small>}
                            {reviewError && (
                                <p
                                    className="rn-review-feedback is-error"
                                    role="alert"
                                >
                                    {reviewError}
                                </p>
                            )}
                            {reviewMessage && (
                                <p className="rn-review-feedback" role="status">
                                    {reviewMessage}
                                </p>
                            )}
                            <button
                                type="submit"
                                disabled={
                                    reviewSubmitting ||
                                    reviewText.trim().length < 10
                                }
                            >
                                {reviewSubmitting
                                    ? "Submitting…"
                                    : "Submit review"}
                            </button>
                        </form>
                    ) : data.reviews?.review_status === "pending" ? (
                        <p className="rn-review-note">
                            Your review is awaiting approval.
                        </p>
                    ) : data.reviews?.review_status === "rejected" ||
                      data.reviews?.review_status === "hidden" ? (
                        <p className="rn-review-note">
                            You can update and resubmit your review.
                        </p>
                    ) : null}
                </section>

                {data.related_products?.length > 0 && (
                    <section className="rn-related-products">
                        <div className="rn-eyebrow">MORE TO EXPLORE</div>
                        <h2>
                            You may also <em>like.</em>
                        </h2>
                        <div className="rn-product-grid pm-grid pm-grid-tight">
                            {data.related_products.map((item) => (
                                <ProductCard key={item.id} product={item} />
                            ))}
                        </div>
                    </section>
                )}

                {recentlyViewed.length > 0 && (
                    <section className="rn-related-products rn-recently-viewed">
                        <div className="rn-eyebrow">
                            PICK UP WHERE YOU LEFT OFF
                        </div>
                        <h2>
                            Recently <em>viewed.</em>
                        </h2>
                        <div className="rn-product-grid pm-grid pm-grid-tight">
                            {recentlyViewed.map((item) => (
                                <ProductCard
                                    key={`recent-${item.id}`}
                                    product={item}
                                />
                            ))}
                        </div>
                    </section>
                )}
            </main>
        </>
    );
}

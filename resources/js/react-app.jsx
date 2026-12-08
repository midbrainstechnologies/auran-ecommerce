import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Link, Routes, Route, Outlet, useLocation, useNavigate } from 'react-router-dom';
import axios from 'axios';
import '../css/react-storefront.css';
import '../css/react-storefront-shop.css';
import '../css/react-product-detail.css';
import '../css/jewellery-product-variants.css';
import '../css/react-cart.css';
import '../css/palmonas-inspired.css';
import '../css/homepage-section-headings.css';
import ProductCard from './components/ProductCard';
import ShopPage from './pages/ShopPage';
import ProductDetailPage from './pages/ProductDetailPage';
import CartPage from './pages/CartPage';
import CheckoutPage from './pages/CheckoutPage';
import OrderSuccessPage from './pages/OrderSuccessPage';
import AccountPage from './pages/AccountPage';
import PageBannerSlider from './components/PageBannerSlider';


const categoryLink = id => `/shop?category=${encodeURIComponent(id)}`;
const shopLink = q => q ? `/shop?q=${encodeURIComponent(q)}` : '/shop';

const Icon = ({ d, children }) => <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{children || <path d={d} />}</svg>;
const HeartIcon = () => <Icon d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" />;
const UserIcon = () => <Icon><circle cx="12" cy="12" r="9" /><circle cx="12" cy="10" r="3" /><path d="M6.5 18.5c1.5-2.3 3.2-3 5.5-3s4 .7 5.5 3" /></Icon>;
const CartIcon = () => <Icon><path d="M3 4h2.5l2 11h10l2-8H7" /><circle cx="9" cy="19" r="1.2" /><circle cx="17" cy="19" r="1.2" /></Icon>;
const SearchIcon = () => <Icon><circle cx="11" cy="11" r="7" /><path d="m20 20-4-4" /></Icon>;

function Header({ cartCount = 0 }) {
    const [mobileOpen, setMobileOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [menuItems, setMenuItems] = useState([]);
    const [megaHidden, setMegaHidden] = useState(false);
    const [navOpenId, setNavOpenId] = useState(null); // phone: which nav item's sub-panel is open
    const location = useLocation();
    const navigate = useNavigate();

    // Close every menu whenever the route/URL changes, and drop focus so the
    // :focus-within hover dropdown cannot stay open on the link that was just clicked.
    useEffect(() => {
        setMobileOpen(false);
        setNavOpenId(null);
        setSearch(new URLSearchParams(window.location.search).get('q') || '');
        if (document.activeElement instanceof HTMLElement && document.activeElement.closest('.pm-nav')) document.activeElement.blur();
    }, [location.key]);

    // Mobile drawer: Esc closes it, page scroll is locked while open, and it closes if the screen becomes desktop-sized.
    useEffect(() => {
        if (!mobileOpen) return undefined;
        const onKey = e => { if (e.key === 'Escape') setMobileOpen(false); };
        const onResize = () => { if (window.innerWidth > 800) setMobileOpen(false); };
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', onKey);
        window.addEventListener('resize', onResize);
        return () => {
            document.body.style.overflow = prev;
            window.removeEventListener('keydown', onKey);
            window.removeEventListener('resize', onResize);
        };
    }, [mobileOpen]);

    useEffect(() => {
        let active = true;
        axios.get('/react-api/categories', { headers: { Accept: 'application/json' } })
            .then(({ data }) => { if (active) setMenuItems(data.menu_items || []); })
            .catch(() => {});
        return () => { active = false; };
    }, []);
    const submit = e => { e.preventDefault(); navigate(shopLink(search.trim())); setMobileOpen(false); };
    return <>
        <div className="pm-announce">Free shipping on orders above ₹999</div>
        <header className="pm-header">
            <div className="pm-header-top">
                <button className="pm-burger" type="button" aria-label="Menu" onClick={() => setMobileOpen(v => !v)}><span /><span /><span /></button>
                <Link className="pm-logo" to="/">MIDBRAINS</Link>
                <form className="pm-search" onSubmit={submit} role="search">
                    <input value={search} onChange={e => setSearch(e.target.value)} placeholder="Search products..." aria-label="Search products" />
                    <button type="submit" aria-label="Search"><SearchIcon /></button>
                </form>
                <div className="pm-tools">
                    <Link to="/account#wishlist" aria-label="Wishlist"><HeartIcon /></Link>
                    <Link to="/account" aria-label="Account"><UserIcon /></Link>
                    <Link className="pm-cart" to="/cart" aria-label="Cart"><CartIcon />{cartCount > 0 && <b>{cartCount}</b>}</Link>
                </div>
            </div>
            <nav className={`pm-nav${megaHidden ? ' pm-nav-mega-hidden' : ''}`} aria-label="Main" onClick={e => { if (e.target.closest('a')) setMegaHidden(true); }} onMouseLeave={() => setMegaHidden(false)}>
                {menuItems.map(item => <div className="pm-nav-item" key={`${item.type}-${item.id}`}>
                    <Link to={item.url} aria-haspopup={item.type === 'category' && item.mega_enabled && item.subcategories?.length ? 'true' : undefined}
                        aria-expanded={navOpenId === `${item.type}-${item.id}` ? 'true' : undefined}
                        onClick={e => {
                            const hasSub = item.type === 'category' && item.mega_enabled && item.subcategories?.length > 0;
                            if (hasSub && window.matchMedia('(max-width: 800px)').matches) {
                                e.preventDefault();
                                const key = `${item.type}-${item.id}`;
                                setNavOpenId(current => current === key ? null : key);
                            }
                        }}>{item.name}{item.type === 'category' && item.mega_enabled && item.subcategories?.length ? <i>⌄</i> : null}</Link>
                    {item.type === 'category' && item.mega_enabled && item.subcategories?.length > 0 && <div className={`pm-mega-menu pm-mega-layout-${item.mega_layout || "auto"}`}>
                        {item.subcategories.map(sub => <div className="pm-mega-column" key={sub.id}>
                            <Link className="pm-mega-heading" to={sub.url}>{sub.name}</Link>
                            {sub.children?.map(child => <Link className="pm-mega-child" key={child.id} to={child.url}>{child.name}</Link>)}
                        </div>)}
                    </div>}
                </div>)}
            </nav>
            {navOpenId && (() => {
                const open = menuItems.find(item => `${item.type}-${item.id}` === navOpenId);
                if (!open) return null;
                return <div className="pm-nav-sheet">
                    <Link className="pm-nav-sheet-all" to={open.url}>View all {open.name} →</Link>
                    {open.subcategories?.map(sub => <div className="pm-nav-sheet-group" key={sub.id}>
                        <Link className="pm-nav-sheet-sub" to={sub.url}>{sub.name}</Link>
                        {sub.children?.map(child => <Link className="pm-nav-sheet-child" key={child.id} to={child.url}>{child.name}</Link>)}
                    </div>)}
                </div>;
            })()}
        </header>
        {mobileOpen && <div className="pm-drawer-backdrop" onClick={() => setMobileOpen(false)} aria-hidden="true" />}
        {mobileOpen && <div className="pm-drawer" role="dialog" aria-label="Menu">
            <div className="pm-drawer-head"><b>MENU</b><button type="button" onClick={() => setMobileOpen(false)} aria-label="Close menu">×</button></div>
            <Link to="/shop" onClick={() => setMobileOpen(false)}>Shop all</Link>
            {menuItems.map(item => <div className="pm-drawer-category" key={`${item.type}-${item.id}`}>
                <Link to={item.url} onClick={() => setMobileOpen(false)}>{item.name}</Link>
                {item.type === 'category' && item.subcategories?.map(sub => <div className="pm-drawer-sub" key={sub.id}>
                    <Link to={sub.url} onClick={() => setMobileOpen(false)}>{sub.name}</Link>
                    {sub.children?.map(child => <Link key={child.id} to={child.url} onClick={() => setMobileOpen(false)}>{child.name}</Link>)}
                </div>)}
            </div>)}
        </div>}
    </>;
}

function Footer() {
    return <footer className="pm-footer">
        <div className="pm-footer-grid">
            <div><h4>Shop</h4><Link to="/shop">All Jewellery</Link>{/* category links are rendered in the main navigation */}</div>
            <div><h4>Help</h4><Link to="/account">My Account</Link><Link to="/cart">My Cart</Link><a href="#">Shipping Policy</a><a href="#">Returns &amp; Exchange</a><a href="#">Contact Us</a></div>
            <div><h4>About Us</h4><a href="#">Our Story</a><a href="#">Jewellery Care</a><a href="#">Privacy Policy</a><a href="#">Terms of Service</a></div>
            <div className="pm-footer-news"><h4>Stay in the loop</h4><p>New arrivals, offers and styling notes. No spam.</p>
                <form onSubmit={e => e.preventDefault()}><input type="email" placeholder="Your email address" aria-label="Email address" /><button type="submit">Subscribe</button></form></div>
        </div>
        <div className="pm-footer-bottom">© {new Date().getFullYear()} Auran Jewellery. All rights reserved.</div>
    </footer>;
}

function ProductRow({ title, sub, products, to }) {
    return <section className="pm-section pm-home-product-section">
        <div className="pm-section-head pm-home-product-heading auran-home-section-heading">
            <div><span className="auran-heading-ornament" aria-hidden="true"></span><h2>{title}</h2>{sub && <p>{sub}</p>}</div>
        </div>
        <div className="pm-home-product-track" role="region" aria-label={`${title} products`} tabIndex={0}>
            {products.map(p => <div className="pm-home-product-slide" key={p.id}>
                <ProductCard product={p} />
            </div>)}
        </div>
        <div className="pm-home-view-all">
            <Link className="pm-home-view-all-button" to={to}>View all</Link>
        </div>
    </section>;
}

function HomePage() {
    const [data, setData] = useState(null);
    const [categories, setCategories] = useState([]);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;
        axios.get('/react-api/categories', { headers: { Accept: 'application/json' } })
            .then(({ data }) => { if (active) setCategories((data.categories || []).filter(category => category.home_cat).slice(0, 6)); })
            .catch(() => {});
        axios.get('/react-api/homepage', { headers: { Accept: 'application/json' } })
            .then(({ data }) => { if (active) setData(data); })
            .catch(() => { if (active) setError('We could not load the collection right now. Please refresh to try again.'); });
        return () => { active = false; };
    }, []);

    const hero = data?.hero_product;
    const banners = data?.banners || (data?.banner ? [data.banner] : []);
    const products = data?.products || [];

    const homeSections = (data?.homepage_sections || []).filter(section => section.products?.length > 0);
    const featuredCollections = data?.featured_collections || [];

    const renderSection = section => (
        <ProductRow key={section.id} title={section.title} sub={section.description} products={section.products} to={section.url} />
    );

    const featuredBlock = featuredCollections.length > 0 && (
        <section className="pm-section pm-featured-collections">
            <div className="pm-section-head auran-home-section-heading">
                <div>
                    <span className="auran-heading-ornament" aria-hidden="true"></span>
                    <h2>{data.featured_collections_title || 'Featured Collections'}</h2>
                    {data.featured_collections_description && <p>{data.featured_collections_description}</p>}
                </div>
            </div>
            <div className="pm-featured-collection-grid">
                {featuredCollections.map(item => (
                    <Link key={item.id} to={item.url} className="pm-featured-collection-card" aria-label="Explore collection">
                        <img src={item.image} alt="" loading="lazy" />
                    </Link>
                ))}
            </div>
        </section>
    );

    return <div className="rn-shell">
        <Header cartCount={data?.cart_count ?? 0} />
        <main className="pm-main">
            {banners.length > 0 ? (
                <PageBannerSlider type="home" initialBanners={banners} />
            ) : (
                <section className="pm-hero">
                    <div className="pm-hero-copy">
                        <span className="pm-hero-tag">The Everyday Edit</span>
                        <h1>Jewellery you'll<br />wear on repeat.</h1>
                        <p>Anti-tarnish, skin-friendly pieces in gold, rose gold and silver tones — made for every day and every occasion.</p>
                        <Link className="pm-btn" to="/shop">Shop Now</Link>
                    </div>
                    <div className="pm-hero-visual">
                        {hero?.image ? <img src={hero.image} alt={hero.name} /> : <div className="pm-card-placeholder"><span>auran</span></div>}
                    </div>
                </section>
            )}

            <section className="pm-cats" aria-label="Shop by category">
                {categories.map(category => {
                    const rawPhoto = category.photo || category.image_url || category.image;
                    const catImage = rawPhoto
                        ? (/^(https?:)?\/\//.test(rawPhoto) || rawPhoto.startsWith('/') ? rawPhoto : `/${rawPhoto}`)
                        : null;
                    return <Link key={category.id} to={categoryLink(category.id)}>
                        <i>{catImage
                            ? <img src={catImage} alt="" loading="lazy" style={{ width: '100%', height: '100%', objectFit: 'cover', borderRadius: '5%', display: 'block' }} />
                            : <span>{category.name[0]}</span>}</i>
                        <b>{category.name}</b>
                    </Link>;
                })}
            </section>

            {error && <p className="rn-error" role="alert">{error}</p>}
            {!data && !error && <div className="rn-loading">Loading…</div>}

            {/* 1st homepage section */}
            {homeSections.slice(0, 1).map(renderSection)}

            {/* Featured collections come right after the 1st section */}
            {homeSections.length > 0 && featuredBlock}

            {/* Remaining homepage sections */}
            {homeSections.slice(1).map(renderSection)}

            {/* Fallbacks when there are no homepage sections */}
            {data && (data.homepage_sections || []).length === 0 && products.length > 0 &&
                <ProductRow title="Best Sellers" sub="Most loved pieces, picked by you" products={products} to={shopLink('bestseller')} />
            }
            {homeSections.length === 0 && featuredBlock}
            {data && (data.homepage_sections || []).length === 0 && products.length === 0 && <div className="rn-empty">New favourites are on their way.</div>}

            <section className="pm-usps">
                {[['Anti-tarnish', 'Made to last, wear after wear'], ['Skin-friendly', 'Safe for sensitive skin'], ['Easy returns', 'Hassle-free exchange'], ['Secure checkout', 'Safe & trusted payments']].map(([t, s]) => <div key={t}><b>{t}</b><small>{s}</small></div>)}
            </section>
        </main>
        <Footer />
    </div>;
}

function SiteLayout() {
    const [cartCount, setCartCount] = useState(0);

    useEffect(() => {
        let active = true;
        const refreshCount = () => axios.get('/react-api/cart', { headers: { Accept: 'application/json' } })
            .then(({ data }) => { if (active) setCartCount(data.item_count || 0); })
            .catch(() => {});
        refreshCount();
        const onCartChanged = event => setCartCount(event.detail?.item_count || 0);
        window.addEventListener('auran-cart-changed', onCartChanged);
        return () => {
            active = false;
            window.removeEventListener('auran-cart-changed', onCartChanged);
        };
    }, []);

    return <div className="rn-shell">
        <Header cartCount={cartCount} />
        <Outlet />
        <Footer />
    </div>;
}

function App() {
    return <BrowserRouter>
        <Routes>
            <Route path="/" element={<HomePage />} />
            <Route path="/react-preview" element={<HomePage />} />
            <Route element={<SiteLayout />}>
                <Route path="/shop" element={<ShopPage />} />
                <Route path="/products/:productId" element={<ProductDetailPage />} />
                <Route path="/cart" element={<CartPage />} />
                <Route path="/checkout" element={<CheckoutPage />} />
                <Route path="/account" element={<AccountPage />} />
                <Route path="/order-success" element={<OrderSuccessPage />} />
            </Route>
            <Route path="*" element={<HomePage />} />
        </Routes>
    </BrowserRouter>;
}

createRoot(document.getElementById('auran-react-root')).render(<React.StrictMode><App /></React.StrictMode>);

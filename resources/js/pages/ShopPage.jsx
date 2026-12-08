import React, { useEffect, useMemo, useRef, useState } from 'react';
import { useLocation } from 'react-router-dom';
import axios from 'axios';
import ProductCard from '../components/ProductCard';
import PageBannerSlider from '../components/PageBannerSlider';
import '../../css/jewellery-catalogue-filters.css';

const readArray = (params, key) => params.getAll(`${key}[]`).map(Number).filter(Number.isFinite);
const initialFilters = params => ({
    category: params.get('category') || '',
    subcategory: params.get('subcategory') || '',
    child_category: params.get('child_category') || '',
    brand: readArray(params, 'brand'),
    size: readArray(params, 'size'),
    color: readArray(params, 'color'),
    min_price: params.get('min_price') || '',
    max_price: params.get('max_price') || '',
    availability: params.get('availability') || '',
    discount: params.get('discount') === '1',
});

const updateUrl = (term, sort, page, filters) => {
    const url = new URL(window.location.href);
    const params = url.searchParams;
    ['q', 'sort', 'page', 'category', 'subcategory', 'child_category', 'min_price', 'max_price', 'availability', 'discount',
        'brand[]', 'size[]', 'color[]'].forEach(key => params.delete(key));
    if (term.trim()) params.set('q', term.trim());
    if (sort && sort !== 'featured') params.set('sort', sort);
    if (page > 1) params.set('page', String(page));
    ['category', 'subcategory', 'child_category', 'min_price', 'max_price', 'availability'].forEach(key => {
        if (filters[key] !== '' && filters[key] != null) params.set(key, String(filters[key]));
    });
    ['brand', 'size', 'color'].forEach(key => filters[key].forEach(value => params.append(`${key}[]`, String(value))));
    if (filters.discount) params.set('discount', '1');
    window.history.replaceState({}, '', url);
};

function FilterSection({ title, children }) {
    return <section className="jc-filter-section"><h4>{title}</h4>{children}</section>;
}

function OptionList({ items, selected, onToggle, labelKey = 'name', showSwatch = false }) {
    return <div className="jc-option-list">
        {items.filter(item => item.count > 0 || selected.includes(Number(item.id))).map(item => {
            const id = Number(item.id);
            return <label className="jc-check" key={id}>
                <input type="checkbox" checked={selected.includes(id)} onChange={() => onToggle(id)} />
                {showSwatch && <i className="jc-swatch" style={{ backgroundColor: item.color_code || '#ddd' }} />}
                <span>{item[labelKey]}</span><small>{item.count}</small>
            </label>;
        })}
        {!items.some(item => item.count > 0 || selected.includes(Number(item.id))) && <p className="jc-muted">No options available</p>}
    </div>;
}

export default function ShopPage() {
    const location = useLocation();
    const params = new URLSearchParams(window.location.search);
    const [term, setTerm] = useState(params.get('q') || '');
    const [sort, setSort] = useState(params.get('sort') || 'featured');
    const [manualIds, setManualIds] = useState(params.get('ids') || '');
    const [page, setPage] = useState(Math.max(1, Number(params.get('page') || 1)));
    const [filters, setFilters] = useState(() => initialFilters(params));
    const [result, setResult] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [mobileFiltersOpen, setMobileFiltersOpen] = useState(false);

    // Menu/mega-menu links navigate client-side (React Router), so the URL changes
    // without remounting this page. Re-read the URL into state on every navigation.
    const firstRender = useRef(true);
    useEffect(() => {
        if (firstRender.current) { firstRender.current = false; return; }
        const next = new URLSearchParams(location.search);
        setTerm(next.get('q') || '');
        setSort(next.get('sort') || 'featured');
        setManualIds(next.get('ids') || '');
        setPage(Math.max(1, Number(next.get('page') || 1)));
        setFilters(initialFilters(next));
        setMobileFiltersOpen(false);
        window.scrollTo({ top: 0 });
    }, [location.key]);

    useEffect(() => {
        let active = true;
        setLoading(true);
        setError('');
        const requestParams = { q: term, sort, page, ...(manualIds ? { ids: manualIds } : {}) };
        Object.entries(filters).forEach(([key, value]) => {
            if (Array.isArray(value)) {
                if (value.length) requestParams[key] = value;
            } else if (value !== '' && value !== false && value != null) {
                requestParams[key] = value;
            }
        });
        axios.get('/react-api/products', {
            params: requestParams,
            headers: { Accept: 'application/json' },
        }).then(({ data }) => {
            if (active) setResult(data);
        }).catch(error => {
            if (active) setError(error.response?.data?.message || 'We could not load products. Please try again.');
        }).finally(() => {
            if (active) setLoading(false);
        });
        return () => { active = false; };
    }, [term, sort, page, filters, manualIds]);

    useEffect(() => updateUrl(term, sort, page, filters), [term, sort, page, filters]);

    const facets = result?.facets || {};
    const categories = (facets.categories || []).filter(item => item.count > 0 || Number(item.id) === Number(filters.category));
    const subcategories = (facets.subcategories || []).filter(item =>
        (!filters.category || Number(item.cat_id) === Number(filters.category)) &&
        (item.count > 0 || Number(item.id) === Number(filters.subcategory))
    );
    const selectedCategory = (facets.categories || []).find(item => Number(item.id) === Number(filters.category));
    const activeTitle = selectedCategory?.name || (term ? `“${term}”` : 'All Jewellery');

    const changeFilter = (key, value) => {
        setPage(1);
        setFilters(current => {
            const next = { ...current, [key]: value };
            if (key === 'category') { next.subcategory = ''; next.child_category = ''; }
            if (key === 'subcategory') next.child_category = '';
            return next;
        });
    };
    const toggleArray = (key, id) => setFilters(current => ({
        ...current,
        [key]: current[key].includes(id) ? current[key].filter(value => value !== id) : [...current[key], id],
    }));
    const clearAll = () => {
        setTerm('');
        setSort('featured');
        setPage(1);
        setFilters({ category: '', subcategory: '', child_category: '', brand: [], size: [], color: [], min_price: '', max_price: '', availability: '', discount: false });
    };
    const activeCount = useMemo(() => {
        return ['brand', 'size', 'color'].reduce((n, key) => n + filters[key].length, 0)
            + ['category', 'subcategory', 'child_category', 'availability'].filter(key => filters[key]).length
            + (filters.min_price !== '' || filters.max_price !== '' ? 1 : 0)
            + (filters.discount ? 1 : 0);
    }, [filters]);

    return <main className="rn-shop-main pm-shop jc-shop">
        {filters.subcategory ? (
            <PageBannerSlider type="subcategory" categoryId={filters.category} subcategoryId={filters.subcategory} />
        ) : filters.category ? (
            <PageBannerSlider type="category" categoryId={filters.category} />
        ) : <section className="pm-banner"><div><h1>{activeTitle}</h1><p>Discover pieces made for every day and every occasion</p></div></section>}

        <div className="jc-toolbar">
            <button type="button" className="jc-mobile-filter-button" onClick={() => setMobileFiltersOpen(value => !value)}>
                Filters {activeCount > 0 && <b>{activeCount}</b>}
            </button>
            <span className="jc-result-count">{result?.pagination.total ?? '—'} pieces</span>
            <label className="pm-sort">Sort By:
                <select value={sort} onChange={event => { setSort(event.target.value); setPage(1); }}>
                    <option value="featured">Featured</option>
                    <option value="bestseller">Best sellers</option>
                    <option value="latest">Newest</option>
                    <option value="name">Name A–Z</option>
                    <option value="price_low">Price: low to high</option>
                    <option value="price_high">Price: high to low</option>
                    <option value="discount">Biggest discount</option>
                </select>
            </label>
        </div>

        <div className={`pm-shop-layout jc-layout ${mobileFiltersOpen ? 'jc-filters-open' : ''}`}>
            <aside className="pm-filters jc-filters" aria-label="Product filters">
                <div className="jc-filter-heading"><h3>Filters</h3><button type="button" onClick={clearAll}>Clear all</button></div>
                <FilterSection title="Category">
                    <OptionList items={categories} selected={filters.category ? [Number(filters.category)] : []}
                        onToggle={id => changeFilter('category', Number(filters.category) === id ? '' : String(id))} />
                </FilterSection>
                {filters.category && subcategories.length > 0 && <FilterSection title="Style / Subcategory">
                    <OptionList items={subcategories} selected={filters.subcategory ? [Number(filters.subcategory)] : []}
                        onToggle={id => changeFilter('subcategory', Number(filters.subcategory) === id ? '' : String(id))} />
                </FilterSection>}
                {filters.category && (facets.child_categories || []).some(item =>
                    Number(item.cat_id) === Number(filters.category) &&
                    (!filters.subcategory || Number(item.subcat_id) === Number(filters.subcategory)) &&
                    (item.count > 0 || Number(item.id) === Number(filters.child_category))
                ) && <FilterSection title="Collection / Child category">
                    <OptionList
                        items={(facets.child_categories || []).filter(item =>
                            Number(item.cat_id) === Number(filters.category) &&
                            (!filters.subcategory || Number(item.subcat_id) === Number(filters.subcategory))
                        )}
                        selected={filters.child_category ? [Number(filters.child_category)] : []}
                        onToggle={id => changeFilter('child_category', Number(filters.child_category) === id ? '' : String(id))}
                    />
                </FilterSection>}
                {(facets.brands || []).some(item => item.count > 0) && <FilterSection title="Brand">
                    <OptionList items={facets.brands || []} selected={filters.brand} onToggle={id => toggleArray('brand', id)} />
                </FilterSection>}
                {(facets.colors || []).some(item => item.count > 0) && <FilterSection title="Metal / Colour">
                    <OptionList items={facets.colors || []} selected={filters.color} onToggle={id => toggleArray('color', id)} showSwatch />
                </FilterSection>}
                {(facets.sizes || []).some(item => item.count > 0) && <FilterSection title="Size">
                    <OptionList items={(facets.sizes || []).map(item => ({ ...item, name: item.name ? `${item.name}: ${item.size}` : item.size }))} selected={filters.size} onToggle={id => toggleArray('size', id)} />
                </FilterSection>}
                <FilterSection title="Price (₹)">
                    <div className="jc-price-fields">
                        <label><span>Min</span><input type="number" min="0" value={filters.min_price} onChange={event => changeFilter('min_price', event.target.value)} placeholder="0" /></label>
                        <label><span>Max</span><input type="number" min="0" value={filters.max_price} onChange={event => changeFilter('max_price', event.target.value)} placeholder="Any" /></label>
                    </div>
                </FilterSection>
                <FilterSection title="Availability">
                    <div className="jc-option-list">
                        {[['in_stock', 'In stock'], ['out_of_stock', 'Out of stock']].map(([value, label]) =>
                            <label className="jc-check" key={value}><input type="radio" name="availability" checked={filters.availability === value} onChange={() => changeFilter('availability', value)} /><span>{label}</span></label>
                        )}
                        <button type="button" className="jc-clear-option" onClick={() => changeFilter('availability', '')}>Any availability</button>
                    </div>
                </FilterSection>
                <FilterSection title="Offers">
                    <label className="jc-check"><input type="checkbox" checked={filters.discount} onChange={event => changeFilter('discount', event.target.checked)} /><span>On sale</span></label>
                </FilterSection>
                <button type="button" className="jc-mobile-apply" onClick={() => setMobileFiltersOpen(false)}>Show {result?.pagination.total ?? 0} pieces</button>
            </aside>

            <div className="pm-shop-results jc-results">
                {error && <div className="rn-error" role="alert">{error}</div>}
                {loading && <div className="rn-loading">Loading pieces…</div>}
                {!loading && !error && result?.products?.length > 0 && <>
                    <section className="rn-product-grid rn-shop-grid pm-grid pm-grid-tight">
                        {result.products.map(product => <ProductCard key={product.id} product={product} />)}
                    </section>
                    {result.pagination.last_page > 1 && <nav className="rn-pagination" aria-label="Product pages">
                        <button disabled={page <= 1} onClick={() => setPage(value => value - 1)}>← Previous</button>
                        <span>Page {result.pagination.current_page} of {result.pagination.last_page}</span>
                        <button disabled={page >= result.pagination.last_page} onClick={() => setPage(value => value + 1)}>Next →</button>
                    </nav>}
                </>}
                {!loading && !error && result?.products?.length === 0 && <div className="rn-shop-empty"><h2>No pieces found.</h2><p>Try adjusting your filters or explore the full collection.</p><button onClick={clearAll}>Clear filters</button></div>}
            </div>
        </div>
    </main>;
}

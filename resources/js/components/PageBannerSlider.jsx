import React, { useEffect, useState } from 'react';
import axios from 'axios';
import '../../css/page-banner-slider.css';
export default function PageBannerSlider({ type='home', categoryId='', subcategoryId='', initialBanners=null }) {
 const [banners,setBanners]=useState(initialBanners||[]); const [index,setIndex]=useState(0); const [autoplay,setAutoplay]=useState(true); const [interval,setIntervalMs]=useState(5000);
 useEffect(()=>{ if(initialBanners) {setBanners(initialBanners); if(initialBanners[0]){setAutoplay(initialBanners[0].autoplay);setIntervalMs(initialBanners[0].interval_ms||5000);} return; }
 let live=true; axios.get('/react-api/banners',{params:{type,category_id:categoryId,subcategory_id:subcategoryId},headers:{Accept:'application/json'}}).then(({data})=>{if(live){setBanners(data.banners||[]);setIndex(0);if(data.banners?.[0]){setAutoplay(data.banners[0].autoplay);setIntervalMs(data.banners[0].interval_ms||5000);}}}).catch(()=>{if(live)setBanners([])});return()=>{live=false};
 },[type,categoryId,subcategoryId,initialBanners]);
 useEffect(()=>{if(!autoplay||banners.length<2)return;const timer=window.setInterval(()=>setIndex(i=>(i+1)%banners.length),interval);return()=>window.clearInterval(timer)},[autoplay,interval,banners.length]);
 if(!banners.length)return null;
 return <section className="auran-page-banner-slider" aria-label="Promotional banners"><div className="auran-page-banner-track" style={{transform:`translateX(-${index*100}%)`}}>{banners.map(b=><div className="auran-page-banner-slide" key={b.id}><img src={b.image} alt="Auran collection banner" /></div>)}</div>{banners.length>1&&<><button type="button" className="auran-banner-arrow prev" aria-label="Previous banner" onClick={()=>setIndex(i=>(i-1+banners.length)%banners.length)}>‹</button><button type="button" className="auran-banner-arrow next" aria-label="Next banner" onClick={()=>setIndex(i=>(i+1)%banners.length)}>›</button><div className="auran-banner-dots">{banners.map((b,i)=><button key={b.id} type="button" aria-label={`Go to banner ${i+1}`} className={i===index?'active':''} onClick={()=>setIndex(i)} />)}</div></>}</section>;
}

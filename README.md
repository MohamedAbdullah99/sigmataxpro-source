# Sigma Tax Pro — Frontend (Next.js)

مشروع Next.js الخاص بموقع Sigma Tax Pro، بيستخدم WordPress Headless مع WPGraphQL و Flexible Sections plugin.

---

## الصفحات المخصصة (Custom Pages)

الصفحات دي ليها Renderer منفصل في `app/[...slug]/page.tsx` وبتشتغل من غير WordPress sections (محتوى ثابت من الـ `.dc.html` files):

| المسار | الـ Renderer | المصدر |
|--------|-------------|--------|
| `/about-us/` | `renderAboutUsPage()` | `about-us.dc.html` |
| `/mobile-apps/` | `renderMobileAppsPage()` | `mobile-apps.dc.html` |
| `/sigmania/` | `renderSigmaniaPage()` | `sigmania.dc.html` |
| `/sigma-1040-tw-web-demo/` | `renderDemoPage()` | `sigma-1040-tw-web-demo.dc.html` |
| `/sigma-1040-tw-desktop-demo/` | `renderDemoPage()` | `sigma-1040-tw-desktop-demo.dc.html` |
| `/sigma-1040-sr-web-demo/` | `renderDemoPage()` | `sigma-1040-sr-web-demo.dc.html` |
| `/sigma-1040-sr-desktop-demo/` | `renderDemoPage()` | `sigma-1040-sr-desktop-demo.dc.html` |
| `/sigma-1040-dr-web-demo/` | `renderDemoPage()` | `sigma-1040-dr-web-demo.dc.html` |
| `/sigma-1040-dr-desktop-demo/` | `renderDemoPage()` | `sigma-1040-dr-desktop-demo.dc.html` |

### كود التعرف على الصفحات (في `page.tsx`)

```typescript
const DEMO_RE = /^sigma-1040-(tw|sr|dr)-(web|desktop)-demo$/;
const ABOUT_US_URI = "/about-us/";
const MOBILE_APPS_URI = "/mobile-apps/";
const SIGMANIA_URI = "/sigmania/";
```

---

## الصفحات الديناميكية (WordPress Flexible Sections)

الصفحات دي بتجيب البيانات من WordPress عبر WPGraphQL وبتستخدم `PageSectionsRenderer`:

| المسار | الـ Renderer |
|--------|-------------|
| `/` (Home) | `renderHomePage()` — بتستخدم sections من Home content |
| `/services/[product]/` | `renderProductPage()` — Product + sections |
| أي URI في SERVICE_URIS | `renderManagedServicesPage()` — sections |
| `/professional-tax-software-comparison-chart/` | `renderComparisonChartPage()` — بتستخدم sections (hero, pricing, comparison_table, features, cta_banner) |
| `/download-demos/` | `renderDownloadDemosPage()` — ثابت + WooCommerce products |
| أي صفحة WordPress تانية | `renderPage()` → `PageSectionsRenderer` → section components |

### أنواع الـ Sections

| النوع | الـ Component | الوظيفة |
|-------|--------------|---------|
| `hero` | `HeroSection` | Hero بعنوان وزر |
| `hero_card` | `HeroCardSection` | Hero مع Card جانبي |
| `hero_text` | `HeroTextSection` | Hero نصي مع أزرار |
| `features` | `FeaturesSection` | Grid كروت ميزات |
| `personas` | `PersonasSection` | كروت شخصيات |
| `faq` | `FaqSection` | أسئلة متكررة |
| `cta_banner` | `CtaSection` | CTA Banner |
| `pricing` | `PricingSection` | كروت أسعار |
| `stats_bar` | `StatsSection` | إحصائيات |
| `testimonials` | `TestimonialsSection` | آراء العملاء |
| `partners` | `PartnersSection` | شعارات الشركاء |
| `lead` | `LeadSection` | فورم تواصل |
| `demo_lead` | `DemoLeadSection` | فورم طلب ديمو |
| `comparison_table` | `ComparisonTableSection` | جدول مقارنة |
| `promo_banner` | `PromoSection` | بانر ترويجي |
| `steps` | `StepsSection` | خطوات |
| `stat_band` | `StatBandSection` | شريط إحصائيات |
| `partner_grid` | `PartnerGridSection` | Grid شركاء |
| `team_members` | `TeamMembersSection` | أعضاء الفريق |
| `contact_info` | `ContactInfoSection` | معلومات الاتصال + فورم |
| `google_map` | `GoogleMapSection` | خريطة جوجل |
| `image_gallery` | `ImageGallerySection` | معرض صور |

---

## Getting Started

```bash
npm run dev
# or
yarn dev
# or
pnpm dev
# or
bun dev
```

افتح [http://localhost:3000](http://localhost:3000).

### Build

```bash
npm run build
```

بيشتغل `next build` وبعدين `scripts/post-build.ps1` عشان يظبط ملفات الـ Static Export.

---

## سجل التغييرات

### 2026-07-11

- **9 صفحات جديدة**: About Us, Mobile Apps, Sigmania, و 6 صفحات Demo (TW/SR/DR × Web/Desktop) بمحتوى ثابت من ملفات `.dc.html`.
- **Custom renderers**: `renderDemoPage()` (parameterized), `renderAboutUsPage()`, `renderMobileAppsPage()`, `renderSigmaniaPage()`.
- **Sigmania gallery**: Lightbox بالصور (+16 صورة) باستخدام CSS `:target` بدل inline event handlers عشان يشتغل مع Server Components.
- **Comparison table fix**: `cellValue` و `cellValueSmall` دلوقتي بيقبلو `"true"` (من الـ checkbox) و `"Check"`.
- **Gallery CSS**: ضفنا `.glb-overlay`, `.glb-close`, `.glb-nav`, `.glb-prev`, `.glb-next`, `.glb-img`, `.gal-thumb` في `globals.css`.

---

## بيئة التشغيل

- Node.js 18+
- متغيرات البيئة في `.env.local`:
  - `WORDPRESS_API_URL` — رابط GraphQL endpoint بتاع WordPress
  - `WP_URL` — رابط WordPress الأساسي
  - `NEXT_PUBLIC_WORDPRESS_API_URL` — للـ client-side

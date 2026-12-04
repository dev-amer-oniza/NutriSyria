# NutriSyria: Project Handoff

Written 2026-12-04 at the end of a ~2-month Claude Code session, for the next session.

**Read order for a new session:**
1. This file: how to work, the current state, and what not to undo.
2. `CLAUDE.md` (Arabic, ~500 lines, loaded automatically). It is the **authoritative, detailed record** of every feature, rule and owner decision, with file paths and test names. This handoff does not repeat it; it points to it, and adds what CLAUDE.md does not hold: working habits, verified repository state, lessons, and open items.
3. `docs/DEPLOY.md`: the server and deploy steps.

Legend: **[verified]** = checked in the code, git or CI on 2026-12-04. **[conversation]** = known only from the conversation history, not visible in the code. **[unknown]** = could not be recovered.

---

## 1. Project overview

**Purpose.** NutriSyria is a Syrian nutrition platform with two halves. [verified]

1. **Admin panel (Filament)** that builds a **food-composition database for Syrian foods** from USDA FoodData Central (Foundation, SR Legacy, FNDDS), with room for local sources later. It then calculates **official nutrition values for restaurant and brand recipes**, which a reviewer approves.
2. **Public site (Blade)** where people:
   - browse approved meals and restaurants;
   - build a health profile (body, activity, goal, allergies);
   - see how well each meal fits them, with a suggested serving;
   - log what they eat ("يومي") and their weekly weight;
   - book a nutritionist, who can set criteria and a nutrition plan.
   - It also runs a "Syrian kitchen" (المطبخ السوري) of platform-owned dishes that visitors can re-cook with their own amounts.

**Vision and goals before launch** (owner, Nov 2026; CLAUDE.md «أهداف ما قبل الرفع»): a solid, simple base people love, then features. The agreed order:
1. Syrian meals plus accurate analyses;
2. speed and N+1 with large data (50 restaurants, 500 meals);
3. security;
4. mobile UX from sign-up to meal rating;
5. the restaurant owner's experience.
- Then the QR / "table code".
- The nutritionist dashboard is deferred until after launch.

**Stack** [verified]:

| Layer | Details |
|---|---|
| Runtime | PHP ≥ 8.3.36, pinned in `composer.json` to the PHP2Shell-patched versions |
| Backend | Laravel 12.74 |
| Admin panel | Filament 4.17 |
| Interactivity | Livewire 3.8, Alpine.js |
| Front end | Tailwind 4, Vite |
| Database | MySQL/MariaDB in production; SQLite in-memory for tests |
| Data tooling | Python (`tools/usda_to_template.py`), run on the owner's PC, not on the server |
| CI | `.github/workflows/ci.yml`: Pint, Larastan level 5, PHPUnit, `composer audit` |

**Size** [verified]:
- 344 commits; PRs #1–#151 all merged into `main`;
- 66 migrations, 37 models, 36 policies;
- 80 test files with about 606 tests, all passing at the last full run.

**Main modules** (`app/`) [verified]:

| Area | Where |
|---|---|
| Panel clusters | `app/Filament/Clusters/{AccessControl, Brands, Consultations, FoodDatabase, ImportReview, Kitchen, ReferenceSettings}` |
| Import pipeline | `app/Services/Import` (`BundleImporter`, `BundleValidator`, `BatchReview`, `RecordFlags`, `MatchingDraft`, `ManualFoodImporter`) |
| USDA live search | `app/Services/Usda` (`FdcClient`, `FdcBundle`, `FdcImporter`, `FdcSearchFilter`) |
| Nutrition engine | `app/Services/Nutrition` (`GramsConverter`, `PortionResolver`, `RecipeCalculator`, `RecipeAnalysisService`, `NutrientGapFiller`, `Contributions`, `Criteria/*`, `Fit/*`, `Plan/*`) |
| Site services | `app/Services/Site` (`MealCatalog`, `RestaurantDirectory`, `PublicCatalogCache`, `MenuView`, `DataCoverage`, `Kitchen/*`) |
| Daily log | `app/Services/Daily` (`DailyLog`, `FoodRequests`, `Weighing`, `ClientDiary`, `DailySuggestions`) |
| Consultations | `app/Services/Consultations` (`ConsultationService`, `ClientWorkspace`, `NutritionistDirectory`) |
| Accounts | `app/Services/Auth` (registration, login, codes, Google, password reset) |
| Access | `app/Auth` (`Access`, `BrandScope`, `AccountRules`), `app/Policies/*` |
| Routes | `routes/web.php` only. There is **no `/api`**. |

---

## 2. Rules that must not be reversed without the owner

Each rule is in CLAUDE.md with its decision code. These are the ones most at risk of being "fixed" by accident.

| Rule | Why | Where |
|---|---|---|
| **Every number has a source.** Records start `pending_review` and are unused until approved. The one exception: a food added from "USDA search" or entered by hand is approved at once under the admin's name. | Trust in the data is the product. | CLAUDE.md rule 1; `RecordReview`, `FdcImporter`, `ManualFoodImporter` |
| **No estimated values** in the platform's numbers. A missing food in "يومي" is logged as "غير محسوب", and the old 300/600/900 kcal sizes were removed. | Same as above. | CLAUDE.md «يومي» 3أ |
| **A portion of another food form is never used.** Raw vs cooked chickpeas differ: 200 g vs 164 g a cup. When portions are ambiguous by more than 1%, the supervisor picks; the code never guesses. | Accuracy | `PortionResolver` |
| **An ingredient that cannot be converted is not counted as zero.** It shows with its reason and blocks approval. | Accuracy | `RecipeCalculator`, analysis page |
| **Borrowing** fills only missing values, from another **approved** record of the **same food and form**, by priority. Missing kcal is first computed from P/F/C (4/9/4). | Agreed method | `NutrientGapFiller` |
| **Re-import never erases supervisor work**: the default portion, corrected weights and rewritten notes stay. | | `BundleImporter` |
| **Source priority**: lab/local 10–50 → Foundation 90 → SR Legacy 100 → FNDDS 120 → manual entry 130. | | `data_sources.priority` |
| **Recipes of restaurants are secret.** Quantities and percentages never reach the site; only ingredient names, allergens and the order of contributions do. | Restaurants' trust | `MealCatalog`, `Contributions`, `MealSuggestions` (restaurants get "on top" suggestions only) |
| **super-admin does not see the restaurant side** (products, categories, recipe analysis). These pages return 404, not 403. | Owner decision | `HiddenFromAdmin`, `ProductPolicy` |
| **Approval is the reviewer role's job** ("مراجع الوصفات والأغذية"); site texts say «مراجع الوصفات», not «أخصائي التغذية». | Owner decision | `Access`, migration `2026_12_02_000000` |
| **Ownership is in code**: a brand owner sees only brands linked in `brand_user`. Permissions are editable in the panel; ownership is not. | Security | `BrandScope`, policies |
| **The user cannot edit their own criteria or template**, only their profile. While a nutritionist link is accepted, the profile is locked. | Owner decision 3أ | `PersonalCriteria`, `EnsureProfileUnlocked` |
| **The platform is for healthy adults and athletes, with allergies only.** No health conditions; not for pregnancy or breastfeeding. The old conditions work is preserved at commit `b76d834`. | It was not verifiable by hand. | CLAUDE.md «التبسيط» |
| **No number or reference from memory** in nutrition code. Rules come from `config/nutrition_criteria.php` and `config/nutrition_references.php`, with sources the owner supplied. | Trust | `NutritionReferencesTest` |
| **No email except login and verification codes.** Every other notice goes to the bell (site or panel). | Owner decision | `SiteNotification` |
| **No queue** (`QUEUE_CONNECTION=sync`) and **no scheduler**. Expiry runs on read (`expireStale`). | Shared cPanel hosting | CLAUDE.md «الإشعارات» |
| **Site sign-up is for plain users only.** Restaurants, brands and nutritionists are activated from the panel. | «التعديل الجذري» | `ClientOwner`, `SiteAuthTest` |
| **The local database is uploaded as-is**, so production uses the same `APP_KEY`; allergies and auth codes are encrypted with it. | Owner decision | `docs/DEPLOY.md` |

---

## 3. Technical architecture: the essentials

This summary is verified against the code; CLAUDE.md has the details per feature.

**Patterns.**
- **Pure classes** hold the logic and take arrays or DTOs, with no database, so they are unit-tested: `BundleValidator`, `RecipeCalculator`, `PortionResolver`, `NutrientGapFiller`, `CriteriaCalculator`, `EnergyCalculator`, `MealFitCalculator`, `MealSuggestions`, `OpeningHours`, `RecordFlags`, `FdcBundle`, `FdcSearchFilter`, `MatchingDraft`, `SportAnswers`, `BmiCalculator`, `NutritionPlanCalculator`.
- A **thin service** reads the database and passes the data in.
- DTOs live in `app/Data/*`; enums in `app/Enums/*` (Filament `HasLabel` for Arabic labels).
- Controllers only route. FormRequests do all validation (`app/Http/Requests`). Services do the work.
- Sensitive columns are **not fillable**: `reviewed_by`, `nutrition_approved_*`, `requested_role`, `google_id`, and all of `consultation_requests`, `meal_logs`, `food_requests` and `nutrition_plans`.

**Database.**
- Core data: `foods`, `food_source_records`, `food_nutrient_values`, `food_portions`, `data_sources`, `nutrients`, `nutrient_source_codes`, `measure_units` and aliases, `import_batches` and rows.
- Restaurants: `brands` (`kind`, `is_platform`, contacts, opening times), `brand_user`, `products`, `product_categories`, `product_recipes` (`servings` decimal, `serving_unit`, `contributions` JSON, `review_requested_at`), `product_recipe_ingredients` (`food_portion_id`, `preparation_id`), `preparations` and their ingredients, `product_review_notes`.
- People: `users`, `user_profiles` (`daily_life`, `work_days`, `exercises` JSON, encrypted allergies), `user_criteria`, `user_diet_templates`, `user_criteria_changes`, `nutritionist_profiles`, `consultation_requests`, `nutrition_plans`, `meal_logs`, `food_requests`, `weight_logs`, `notifications` (`format` = site or filament), `auth_codes`.
- Spatie permissions; roles carry `label`, permissions carry `label` and `description`.
- Every table is utf8mb4 (migration `2026_12_05_000000`).

**Auth and access.**
- `strictAuthorization()` is on in the panel. Every model needs a policy; they extend `DeniesByDefault`.
- `User::allows()`; `Access::PANEL_ROLES`: super-admin, brand-owner, nutritionist, reviewer.
- Site login is by email with a 6-digit code, plus Google via Socialite.
- Throttles: `auth-forms`, `auth-codes`, `daily`, `recipe-analyze`.

**Calculations** (details in CLAUDE.md):
- **Energy**: TDEE = Mifflin BMR × day factor (FAO) + exercise extra (Compendium 2024 METs). Goal −500 / 0 / +300, with floors of 1200 for women and 1500 for men. `EnergyCalculator`, `CriteriaCalculator`.
- **Macros**: protein in g/kg (1.2 or 1.6, at most 35% of energy); fat 30%, lowered toward 20% if carbs fall under 45%; carbs take the rest. Athlete carbs follow ACSM 2016.
- **Meal fit**: each limit is compared with the meal's share (30% of the day, or the nutritionist plan's lunch). The level comes from the largest excess: ≤10% / ≤25% / ≤50% / more. Shortfalls are notes only. An allergen gives level 1.
  - Countable "pieces" go up to 6.
  - Other serving units suggest a fraction in quarters.
  - Code: `MealFitCalculator`.
- **Public catalog cache**: `PublicCatalogCache`, versioned. Model events flush it. **Writes through `DB::table` do not flush it**, so call `flush()`. Bump `SHAPE` (now **8**) whenever `MealFacts` or `RestaurantFacts` gains a field.
- `Model::preventLazyLoading()` is on outside production. Lists that a row-per-row query would slow have fixed-query tests.

**Integrations and configuration** (`.env`):

| Setting | Purpose |
|---|---|
| `FDC_API_KEY` | USDA live search. **Never tested against the real API.** |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` | The Google button shows only when both are set. |
| `CLOUDINARY_*` | Kept in config only. Images live on the server disk (`public`). |
| `MAIL_*` | `log` locally; on the server, a domain mailbox over smtps 465. |
| `PYTHON_BIN` | `config('services.python.bin')`, for the matching tool. |

- **`env()` is forbidden outside `config/*.php`**, because the server runs `php artisan optimize`. `ProductionReadinessTest` guards it.
- Timezone for "day" logic: `config('site.daily.timezone')` = Asia/Damascus; the server is UTC.

**Front end.**
- Site CSS is in `resources/css/site/*.css`, inside `@layer components`, in rem. Never set a font size under 0.8125rem.
- `origin.css` is loaded last and holds the lists of classes that get the "origin arc". Meal, restaurant and meal-page cards are **deliberately not in those lists**.
- Identity tokens are in `tokens.css`. Carbohydrates are now wheat `#b8975f` (PR #151).
- The panel theme is `resources/css/filament/admin/theme.css`; its variables sit in `:root`, with no hard-coded colours elsewhere.
- Image fields go through `ImageUpload::apply`. The FilePond script in `AdminPanelProvider` converts images to WebP, scales them to 1600px and **strips the original image head** (PR #149).

---

## 4. State of the work

**Repository** [verified 2026-12-04]:
- `origin/main` = `ec3c72c` (merge of PR #151).
- Working branch `claude/stoic-hamilton-g8qg51` = `ebfa562`, which is already inside main. The working tree is clean. No open PR.
- Another remote branch, `claude/gifted-ramanujan-4e1v7c`, holds an old InfinityFree demo build (`fc8999f`). It is not part of current work.

**Implemented and merged.** CLAUDE.md lists each with its tests:
- **Data**: the food database, the import pipeline with its review queue and flags, matching without Excel, USDA live search, manual food entry.
- **Restaurant side**: recipes in the product form, preparations ("تحضيراتي"), analysis and approval, review notes, the reviewer role, roles and permissions CRUD, clients (restaurant or brand), menu categories, the Syrian kitchen with three CSV menus (27 dishes) and `kitchen:import`.
- **Site**: home, meals, meal page (redesigned in #150: three cards, simple verdict, serving units), restaurants (redesigned with "open now" in #148), the Syrian kitchen plus "cook it your way", how-we-verify, goals, sources, about, for restaurants.
- **Accounts**: email codes and Google sign-in, onboarding, the "daily needs" page, BMI.
- **People features**: nutritionists, booking, client workspace, nutrition plan with meals, "يومي" with weekly weight, the nutritionist's diary view, bell notifications.
- **Panel identity and deploy**: the panel's visual identity; deploy readiness, CI, removal of the old API, tenancy and Sanctum.

**Recent changes, PRs #148–#151.** The owner reported on 2026-12-04 that all four are **deployed on the server** [conversation]:

| PR | Change | Server steps |
|---|---|---|
| #148 | Restaurant page and "open now" | Migration `2026_12_06_000000` |
| #149 | JPG→WebP upload fix | Images uploaded broken before it must be re-uploaded by hand (owner chose ب) |
| #150 | Meal page redesign and `ServingUnit` | Migration `2026_12_07_000000`. The owner sets each product's serving unit (default: plate). |
| #151 | Carbohydrate colour | `npm run build` |

Server steps after a merge:
1. `git pull`. If Filament public files conflict, first run `git checkout -- public/js/filament public/css/filament`.
2. `php artisan migrate`, when there is a migration.
3. `npm run build`, or upload `public/build`.
4. `php artisan optimize`.

**Not started, or only partly done:**

| Item | State |
|---|---|
| The pre-launch list | Step 2 onward (speed and N+1 at scale, security, mobile UX, restaurant-owner UX) is the agreed next work [conversation]. Step 1 waits on the owner to approve the dishes in the panel. |
| Restaurant dashboard, stage ③ | Home and product list as cards: not started. |
| Missing site pages | `/contact` and `/privacy` show "soon" [verified]. The table code / QR is not built; build it only after the final domain. |
| Small agreed improvements (CLAUDE.md «الخطوة التالية» 5) | **Not done** [verified]: negative USDA carbs stored as 0; codes `1085` and `2033` not in `nutrient_source_codes.csv`; unit aliases (link, roast, steak…). |
| Paid features | No payment system exists ("لا دفع الآن"). |
| Panel protection | A secret admin URL and 2FA are deferred until after launch. |

**Known issues and technical debt:**
- **Security**: a Cloudinary secret was once committed and is still in git history. **The owner rotated it on 2026-12-04**, so the old one no longer works. The owner also **deleted** the local admin `admin1@gmail.com` / `1234` [conversation]. `AdminSeed` still creates that account locally, and asks for credentials on the server.
- **Leftovers** [verified]: `stubs/nwidart-stubs/` is still tracked although nwidart was removed. `vite-module-loader.js` and the `order_system/` folder exist locally but are untracked.
- **Larastan**: `phpstan-baseline.neon` has 207 old entries. New ones fail CI, so shrink the baseline over time. Larastan **cannot run in the cloud session** (composer cannot authenticate to GitHub), so CI is the check; add `@property` docblocks for new model columns.
- **"About" page**: the text is the owner's and claims things the system does not do yet: a hard-coded "209 أغذية", the EMFID source, nutritionist names shown on meals.
- **Deleting an ingredient** does not mark a recipe as "changed after approval".
- **The investor document** "دقة بيانات NutriSyria" has an open question: keep the 10–20% figure or not.
- **Still pending: a reference for the +300 kcal** goal.

---

## 5. Lessons learned and rejected approaches

The reason the code looks the way it does.

- **Simplification (Nov 2026).** 22 health conditions, 19 templates and "verified / pending" layers made results impossible to check by hand. All of it was removed; it is preserved at `b76d834`, and PR #89 (kidney) was closed unmerged. **Do not re-add conditions in bulk**; they come back one at a time on request.
- **Image upload bug (#149).** Filament keeps the JPEG header by default. Glued onto WebP data, it produced broken files: `.bin`, `validation.dimensions` on round avatar fields, dishes that saved but never showed. Fix: `imageTransformOutputStripImageHead: true`.
- **RTL digits.** «3 قطع» renders reversed, so counts 3–10 are written as words (`ServingUnit::FEW`).
- **utf8mb4.** XAMPP without strict mode silently saved Arabic as «???». The server failed with «Incorrect string value».
- **Livewire re-renders the whole form** on each change. Lists in recipe rows are built once per request through `IngredientRows::memo`; the change cut 247 queries to 84. **Any new list in a row must go through `memo`.**
- **Mobile panel input.** The select dropdown always opens below the field, inputs use 16px fonts so iPhone does not zoom, and number fields use `inputMode`.
- **Blade.** Do not mix `@php(...)` and `@php … @endphp` in one file.
- **Tests.** Do not switch users inside one test that opens panel pages; it gives a fake 500. `approvedMeal(['brand_id'=>…])` does not override brand_id (array `+`); use `forceFill()->saveQuietly()`.
- **`meals:contributions`** must not touch `updated_at`, or approved meals turn into "changed after approval".
- **Rejected designs.** Each was tried and refused by the owner:
  - extra "liveliness" on the meal page (option «أ ج د», reverted at the owner's request);
  - coloured or tiled values blocks;
  - the origin arc on meal, restaurant and meal-page cards;
  - a hero example card on home;
  - a light veil on the mobile hero;
  - the earlier sage and then yellow (`#d39b3a`) carb colours;
  - small/large plate sizes (decision 7أ: grams only).
- **External sources.** PMC, NAP and Cloudflare-protected sites block the bot. Ask the owner for the text; never fill it in from memory.
- **Deferred features.** One feature the owner discussed was deferred on purpose. The owner asked that it not be written into CLAUDE.md, so it is not described here either; ask the owner.

---

## 6. Pending tasks and next steps

**Waiting on the owner:**
1. ~~Deploy #148–#151~~ (done 2026-12-04). Still to do: set each product's serving unit, and re-upload images that were broken before #149.
2. Approve the imported records (Foundation and SR Legacy together) and the Syrian kitchen dishes in the panel.
3. ~~Rotate the Cloudinary key, delete `admin1`~~ (done 2026-12-04). Still to decide: the investor document's 10–20% question.

**Recommended next development, in order** (the agreed pre-launch list):
1. **Speed and N+1 at scale**: seed 50 restaurants and 500 meals, then measure pages and panel lists.
2. **Security pass before launch.**
3. **Mobile UX**, from sign-up to rating.
4. **Restaurant-owner dashboard**, stage ③ (cards).
5. Small improvements (`1085`/`2033`, negative carbs, unit aliases). Then `/contact`, `/privacy`, and later the QR code.

**Do not change without discussion:** everything in section 2, the owner's texts (About page, team names, competition names), the identity colours and tokens, and the meal-page and restaurant-page designs just approved.

---

## 7. How the owner wants to work [conversation, plus CLAUDE.md]

- **Language**: reply in **simple Syrian Arabic**, short, with kitchen examples rather than programming terms. The owner likes screenshots.
- **Explain before any big change, and wait for approval.** Split work into steps; after each, say what changed and what is needed from them.
- **Decisions**: offer options with a recommendation, labelled 1أ / 1ب, 2أ / 2ب… The owner answers like «1أ 2ب 3أ».
- **Design changes**: build locally, take a screenshot, send it, and **wait for approval before committing**. If a stop hook asks to commit while waiting, reply briefly in Arabic that the work is held for review.
- **Pull requests**:
  - Open one **only when asked** (usually «طبّق وافتح PR»).
  - Before pushing, check whether the previous PR merged. If it did, restart the branch from `origin/main` (stash, `git checkout -B claude/stoic-hamilton-g8qg51 origin/main`, then `stash pop`); never force-push. Once a PR merged before a commit reached it, and a fix was lost.
  - Use branch `claude/stoic-hamilton-g8qg51` unless the session says otherwise.
  - No model names in commits or PRs.
  - Create PRs with `gh api repos/dev-amer-oniza/nutrisyria/pulls …`; the `gh pr` porcelain does not work here.
  - After opening a PR, subscribe to its activity. Once it merges, give the owner the server steps.
- **Before each commit**:
  1. `vendor/bin/pint --dirty`;
  2. `php vendor/bin/phpunit`, all green;
  3. check the diff contains no secrets;
  4. update CLAUDE.md for the change.
  - In the cloud session, run composer with `--ignore-platform-req=php`, because the container has PHP 8.3.6.
- **Security**:
  - Never write secrets into the repo: app passwords, DB passwords, `APP_KEY`.
  - Never ask the owner to send secrets; they put keys in `.env` themselves.
  - Remind them to cover secrets in screenshots.
  - Never put personal data in external requests.
- **Code style**:
  - Pure logic classes with unit tests, and thin services over the database.
  - Arabic texts in the UI, English in code and comments.
  - Every new Resource needs a policy.
  - Every new image field goes through `ImageUpload`.
  - Every new site card class must be added to `origin.css` lists only if it should have the arc; a new card grid goes into `GRIDS` in `site.js`.
  - A new detail page gets a back button.
- **Local preview** [conversation]: run `php artisan serve` with `DB_CONNECTION=sqlite`, `DB_DATABASE` pointing at a copy of the DB, and `CACHE_STORE=array`, started with `run_in_background`; screenshots come from Playwright. The previous session's preview DB lived in its scratchpad and is **lost** with the container.

---

## 8. Verification and gaps

- **Verified on 2026-12-04**: the git state, PR numbers and commits, migration and test counts, dependency versions, the CI workflow, the `.env` keys, the "soon" routes, the missing `1085`/`2033` codes, and the leftover stubs.
- **From conversation only**: the owner's working preferences, the rejected designs, and the deploy steps per PR. The owner reported #148–#151 deployed, the Cloudinary key rotated and `admin1` deleted (2026-12-04); not checkable from here.
- **Unrecoverable**:
  - the exact contents of the owner's local and server databases (which products exist, what is approved);
  - the coverage Excel report and the investor document, which sit outside the repo;
  - the reasons behind some early decisions from before CLAUDE.md was kept, i.e. before PR #8 (Oct 2026).

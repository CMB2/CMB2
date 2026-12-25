# CMB2 Conventions & Blast-Radius Notes

CMB2 is an opinionated, 10+-year-old library bundled inside hundreds of themes
and plugins. This file is the compounding knowledge base of its conventions,
architectural seams, and back-compat blast radii — written for both human
contributors and AI agents.

**Reading rule:** consult this file before changing anything under `includes/`,
`bootstrap.php`, or `init.php`.

**Capture rule:** when a code review catches a convention violation or a
back-compat near-miss, the fix must land alongside a new or updated entry here,
on the same branch. Each entry cites the canonical in-code example — the code
is the spec; this file is the index to it.

**Delegation rule (AI agents):** subagents don't inherit this context. Work
orders delegating changes must quote the relevant entries verbatim.

---

## C1 — Per-box features hook up via `cmb2_init_hookup_{$cmb_id}`

**Rule:** A feature that attaches to boxes (hookup, REST, notices, anything
box-aware) registers a `maybe_init_and_hookup( CMB2 $cmb )` static on the
box-specific `cmb2_init_hookup_{$cmb_id}` action, added in the `CMB2`
constructor. The feature class *self-guards*: it receives every box and decides
for itself whether it applies (e.g. `CMB2_REST` checks `show_in_rest`).

**Canonical example:** `includes/CMB2.php` constructor (the
`CMB2_Hookup`/`CMB2_REST` `add_action` pair); fired from `bootstrap.php`'s
`cmb2_init_hookup_{$cmb->cmb_id}` loop; contract in
`CMB2_Hookup_Base::maybe_init_and_hookup()`.

**Anti-pattern:** registering a global hook elsewhere and scanning
`CMB2_Boxes::get_all()` to find relevant boxes. Two sources of truth for
"which boxes does this apply to", misses late-registered boxes, and bypasses
the per-box action seam developers use to unhook features from a single box.

**Blast radius:** extenders unhook/re-order `cmb2_init_hookup_*` callbacks per
box; a feature wired outside that seam won't respect their customizations.

## C2 — `bootstrap.php` is generic lifecycle only

**Rule:** `bootstrap.php` contains only the init ceremony: `do_action` /
`apply_filters` lifecycle events and the box-instantiation loops. No
feature-specific class references, ever. Feature wiring belongs in the `CMB2`
constructor (per-box features, see C1) or in the feature's own file.

**Canonical example:** `bootstrap.php` — note it ends "End. That's it, folks!"
and has barely changed since 2.2.0.

## C3 — The self-electing loader makes every behavior change site-wide

**Rule:** `init.php` version-elects: when multiple copies of CMB2 are bundled
(themes + plugins commonly each ship one), the *newest* copy wins and serves
ALL registered boxes on the site. Any default-behavior change therefore
propagates to every bundling product the moment one of them updates.

**Consequence:** behavior flips ship staged — opt-in first (default-off filter
+ notice + docs), default-on only in a later release. Never flip a default in
the same release that introduces the switch.

**Canonical example:** `init.php` (the `CMB2_Bootstrap_*` priority dance);
staged-rollout example: the `cmb2_rest_enforce_options_page_read_permissions`
filter (default false).

**Exception — not staged when core already denies the read:** a default may
flip in the release that adds it when WordPress core's own REST API already
refuses the same read, and the authenticated readers who can legitimately see
the object still pass. The REST object gate (C4) for non-public post statuses
and for comments ships on by default under this exception: core returns 401
for those objects, and editors, authors and preview flows authenticate and
pass `read_post` / `edit_comment`. The same reasoning is C12's "not staged".
It does not cover reads core allows in a case CMB2 users rely on, which is why
the user rule is staged.

**Exception — not staged when the old behavior discards an explicit value:** a
fix that stops CMB2 from dropping a value the user actually submitted (a
registered option, a typed entry) ships on by default. Staging it would keep a
data-loss bug as the default; only code that depends on the loss can break.
The changelog names the observable change — what is now stored, and what
`metadata_exists()`, save hooks, and `default` fallback now see. Precedent:
dba5776e (2.2.2, group fields keep `'0'`) and 7e521ed8 (#135, falsey values).
It does not cover changing how a kept value is *interpreted* — reading a
stored slug as an ID, say — which is a format change and stays staged.

## C4 — REST reads are public within core's object visibility; permission filters are the escape hatch

**Rule:** Boxes with `show_in_rest` readable expose reads publicly — this
mirrors WP core's `show_in_rest` semantics for object meta and is intentional,
not an oversight. Core's meta is public only for objects its REST controllers
show to the requester, so CMB2's field reads are public *within core's object
visibility*: a read of a post, comment or user core hides from the current user
is denied (`CMB2_REST_Controller::maybe_gate_read_by_object()`). Per-request
overrides go through the existing `cmb2_api_get_box_permissions_check` /
`cmb2_api_get_field_permissions_check` / `cmb2_api_get_fields_permissions_check`
filters, which always run last and have final say: a filter returning `true`
restores a read the object gate denied. New permission logic must run *before*
them and must not remove them.

**Object gate shape:**

- The object checked is the one the box resolved after `initiate_rest_box()`
  (`$cmb->object_id()` / `$cmb->object_type()`), not the raw request, so a read
  with only `object_id` (the `_rendered` path) or with the box's own fallback
  id (`$_REQUEST['post']` etc., see C13) is gated on the object the fields
  actually read. Core types are checked by `absint()` of the id, the way the
  metadata API reads them.
- Posts re-implement core's `WP_REST_Posts_Controller::check_read_permission()`
  status logic (`publish` / `read_post` / public status / `inherit` → parent)
  rather than calling it: core's method also requires the post type to be shown
  in REST, and CMB2 boxes commonly live on post types that are not. That type
  rule applies, to the requested post and to an `inherit` post's parent, only
  when that post's type is not one of the box's own (`is_box_type()`): it then
  needs a `show_in_rest` type or `read_post`, and an unregistered type is
  denied (`can_read_post_type()`). Without it, a box for
  `post` reads any post id's value for a shared meta key, including posts of a
  hidden type core's routes never serve. Password-protected posts stay
  readable, as core returns their meta.
- Comments mirror `WP_REST_Comments_Controller::check_read_permission()`,
  including its parent-post rule (`check_read_post_permission()`): the parent's
  type follows the rule above, and a comment on a password-protected post needs
  `edit_post` on it;
  users mirror `WP_REST_Users_Controller::get_item_permissions_check()` (self,
  `edit_user`, `list_users`, or published posts in REST post types).
- Terms, options pages (the read gate in C8) and non-core types from
  `cmb2_set_box_object_type` are not gated: core shows terms publicly, and
  there is no core rule to mirror for the others.
- The single-field read gates in `get_item_permissions_check_filter()`, after
  `maybe_gate_read_by_capability()`. The fields collection gates the object
  **once**, in `get_items_permissions_check()` before
  `cmb2_api_get_fields_permissions_check`, so a hidden object is a 401, not
  `200 {}`, and the collection filter's `true` is not undone per field.
- The gate is only correct if each field reads the object the gate checked.
  `CMB2_REST::field_can()` rebuilds a cached `CMB2_Field` whose object differs
  from the box's, so a second in-process request for another object never
  serves the first object's value; a single request still builds each field
  once.

**Staging:** posts and comments are gated by default (see the exception in
C3). Users follow the `rest_enforce_user_read_permissions` box prop, else the
`cmb2_rest_enforce_user_read_permissions` filter (default false, C8 shape). A
user read the future default would deny fires `_deprecated_argument()`
(the `X-WP-DeprecatedParam` header under `WP_DEBUG`) plus one `error_log()`
line under `WP_DEBUG_LOG`, only when neither the prop nor the filter declares a
choice. The filter defaults to `null`, and only an explicit `true`/`false` is a
choice, so a callback that sets one box and passes its input through for the
rest leaves the notice on for those other boxes.

**Canonical example:** `CMB2_REST_Controller::maybe_gate_read_by_object()`,
`CMB2_REST_Controller_Fields::get_item_permissions_check_filter()`; pinned by
`tests/test-cmb-rest-object-read-permissions.php` and
`tests/test-cmb-rest-controllers.php`.

**Blast radius:** headless/decoupled front-ends read box data anonymously for
public display. Tightening reads beyond core's visibility by default breaks
them — hence the staged approach in C3, scoped to options-page boxes (matching
core's settings-vs-meta distinction) and to users with no published posts (the
"team directory" case).

## C5 — The `capability` box prop means "who sees the admin screen"

**Rule:** `capability` (default `manage_options` for options pages) governs the
admin page. Reusing it for other gates (REST, front-end) conflates concerns —
acceptable only where the semantic genuinely matches (e.g. options-page REST
reads mirror the settings screen), and even then behind its own switch.

**Canonical example:** `includes/CMB2.php` `$mb_defaults['capability']` usage in
`CMB2_Options_Hookup`.

**Where the semantic does match:** an options-page target's *object id is the
option name* the data lands in, so "may write this option" and "may use this
settings screen" are the same question — see
`CMB2_Ajax::can_cache_for_options_page()`. Note the shape: the box that
declared the option key is also the only place a capability for it exists, so
looking the box up both supplies the check and bounds the accepted option keys
to ones a box declared. An id no box claims has no capability to consult, and
is therefore not a target.

## C6 — Autoloader paths are case-sensitive by prefix

**Rule:** `cmb2_autoload_classes()` maps `CMB2_REST`/`CMB2_REST_*` (exact case)
to `includes/rest-api/`, `CMB2_Type*` to `includes/types/`, everything else to
`includes/`. A class named `CMB2_Rest_Foo` (lowercase "est") deliberately lands
in `includes/` — name classes with full awareness of which directory the prefix
routes to, and match filename to class name exactly.

**Canonical example:** `includes/helper-functions.php` `cmb2_autoload_classes()`.

## C7 — PHP floor is 7.4; local tests don't prove it

**Rule:** All code must run on PHP 7.4. Local `npm run phptests` runs PHP 8.3
only; the 7.4 floor is guarded exclusively by the CI matrix (`phpunit.yml`).
"Passes locally" is necessary, never sufficient. (Tooling details: CLAUDE.md
"Testing Strategy".)

## C8 — Configuration over code: box props are the primary interface

**Rule:** A new per-box behavior must be reachable as a **box registration
property**. The registration array is the interface CMB2 developers actually
use — and the one a bundling theme/plugin can ship per box — so it is the
primary layer; filters are the secondary, site-wide layer for cross-cutting
policy. When a behavior has both, the box prop wins outright and the filter
governs only the boxes that left the prop unset. That way a box declares its
intent once, in the array where it was registered, and keeps it across a later
default flip (C3).

**Canonical examples:** `includes/CMB2.php` `$mb_defaults` — `show_in_rest`,
`capability`, and `rest_read_capability`. The last one is the shape to copy,
reading exactly as plain English: `false` = "no" (REST reads disabled for
everyone, via core's `do_not_allow`); `true` = "yes, everyone" (alias of
`'exist'`, the capability WP grants every visitor); `'box-capability'` = the
box's own `capability` prop (the only non-duplicating spelling — naming the cap
copies a value that lives elsewhere and can drift); any other capability string
= only its holders; unset = the default policy (and the staged flip, C3). It
cascades field → box → default like `show_in_rest`. Precedence is resolved in one
place, `CMB2_REST::get_rest_read_capability()`, and consumed by
`CMB2_REST_Controller::maybe_gate_read_by_capability()`.

**Value semantics — a prop value must read correctly in plain English.** A
config value is documentation; if its plain-English reading is ambiguous or
contradicts its behavior, it's the wrong value. `rest_read_capability` went
through this exact wringer: `false` originally meant "reads are public (no
capability required)" — but it *reads* as "REST read capability? no", i.e.
reads disabled. The fix wasn't banning the boolean; it was making the meaning
match the reading (`false` now disables reads; `true` now means everyone).
Corollaries: booleans are fine only when yes/no is the honest answer to the
prop's name read as a question; when the answer is a *which* (which
capability?), every value is a real answer; and prefer WP-canonical vocabulary
over invented sentinels — `'exist'` (granted to everyone) and `do_not_allow`
(denied to everyone) bound the range, so neither "public" nor "disabled" needs
special-casing.

**Anti-pattern:** shipping a filter-only interface for per-box behavior. It
forces every developer to write a callback that re-derives "which box is this?"
from the filter args, cannot be expressed in the registration array a theme or
plugin already ships, and leaves no way to declare per-box intent — the filter
answers site-wide, so a site with a single box needing the old behavior has to
special-case every box by hand.

**Blast radius:** props are public API forever — name them for the behavior,
not the implementation. Adding one to `$mb_defaults` also changes the array
pinned by `Test_CMB2_Core::test_defaults_set()`; update that fixture in the same
commit.

## C9 — The registered-setting `sanitize_callback` sits on CMB2's own save path

**Rule:** The `sanitize_callback` passed to `register_setting()` must be a
passthrough. Core attaches it to `sanitize_option_{$option_name}`, which
`update_option()` fires — so it runs on every CMB2 options-page save, not only
on settings submitted through core's `options.php`. Real sanitization happens
earlier and per field type, in `CMB2_Sanitize`, before the option array is
assembled.

**Consequence:** anything that transforms values in that callback applies one
field type's rule to every field type at once. A `map_deep( $value,
'sanitize_text_field' )` there strips HTML from `wysiwyg` fields, collapses
newlines in `textarea`s, and flattens group/repeatable arrays — silently, on
save, with no recovery. The callback exists only so wp.org's Plugin Check
(`PluginCheck.CodeAnalysis.SettingSanitization`) sees one; it is not a
sanitization seam.

**Canonical example:** `cmb2_sanitize_option_passthrough()` in
`includes/helper-functions.php`, passed from
`CMB2_Options_Hookup::hooks()`; the save path it lands in is
`CMB2_Options_Hookup::save_options()` → `CMB2::save_fields()` →
`CMB2_Options::set()` → `update_option()`.

**Blast radius:** every options page in every bundling product, and any
third-party `update_option()` on a CMB2 option key. Requested in
CMB2/CMB2#1533 with a transforming callback attached; that patch was declined
for this reason.

**Related:** new `cmb2_*` helpers in `includes/helper-functions.php` are *not*
wrapped in `function_exists()` — the version election (C3) loads exactly one
copy of `includes/`. Only the PHP-polyfill functions at the end of that file
are guarded, because those names can come from elsewhere.

## C10 — Escaping-exception types escape values in their final context

**Rule:** A field type listed by `CMB2_Field::escaping_exception()` receives
its stored value without generic escaping. Its renderer must validate the
value shape and escape each value for the exact HTML context where it is used.
`CMB2_Utils::concat_attrs()` only assembles pre-escaped attributes.

**Canonical example:** `CMB2_Type_File_List::render()` validates its positive
integer attachment IDs, ignores malformed stored entries, runs each URL
through `CMB2_Sanitize::sanitize_and_secure_url()` (the same sanitizer the
save path uses, so render and save agree), then applies `esc_attr()` before
passing it into a hidden input attribute. URL sanitization and attribute
escaping are separate jobs: `esc_attr()` alone leaves a `javascript:` URL
intact.

**Blast radius:** escaping an entire structured field before rendering can
corrupt values needed by type-specific output. Leaving a renderer boundary
unescaped lets malformed stored values alter the generated markup.

## C11 — Default field displays escape stored text at the output boundary

**Rule:** `textarea_code` is a source-code editor, so its save path preserves
valid PHP, HTML, and JavaScript rather than applying `wp_kses_post()` or a text
sanitizer that would corrupt the code. `CMB2_Sanitize::textarea_code()` accepts
scalar input while retaining its historical entity-decoding and slash-removal
behavior. Default field renderers must escape stored field values for the output
context, including values loaded directly from metadata or written by custom
callbacks. This rule applies both to admin columns and to front-end values
rendered by the default `display_cb`.

**Canonical examples:** `CMB2_Display_Textarea_Code::_display()` applies
`htmlspecialchars()` with `ENT_SUBSTITUTE` and an explicit UTF-8 charset inside
a `<pre class="cmb2-code">` wrapper. It double-encodes existing entities so
users see the original source literally, and substitutes malformed character
sequences instead of blanking the value. The old `<xmp>` raw-text element
displayed entities verbatim but let its closing tag break out. The fallback
`CMB2_Field_Display::_display()` and
`CMB2_Display_Text_Money::_display()` use `esc_html()` for their plain-text
values, where WordPress's normal entity handling applies. Literal code needs the
more specific encoding above so existing entities remain part of the displayed
source text. Select and multicheck option labels and `show_option_none` come
from developer-supplied configuration, not stored field values; those labels
may intentionally contain markup and retain their existing rendering contract.

**Blast radius:** filtering markup on save breaks the field's core purpose and
silently rewrites code stored by existing integrations. Escaping only on save
does not protect legacy values or values written directly through metadata APIs.
The textarea-code column wrapper changed from `xmp.cmb2-code` to
`pre.cmb2-code`; integrations styling or selecting the old element name must
update their selector. The default `display_cb` also uses these renderers for
front-end value output, not only admin columns.
Custom `display_cb` and `display_class` implementations own their own output
escaping and are not changed by the default renderer rules above.
The repository PHPCS rules exclude `WordPress.Security.EscapeOutput`, so these
renderer boundaries rely on this convention and their regression tests.

## C12 — REST `object_type`/`object_id` are validated against the box's registration

**Rule:** on the CMB2 boxes/fields endpoints, the request's `object_type` and
`object_id` choose the storage a box reads from and writes to, while the
permission logic (C4, C5, the options-page read gate) reasons from the box's
*registered* types. The two must agree, so the request is validated against the
box before either value is applied:

- `object_type` must be a storage type the box is registered for. Registered
  types map to storage types the way `CMB2::mb_object_type()` maps them: core
  object types (`post`, `user`, `comment`, `term`, `options-page`) store as
  themselves, any other registered type (a post type such as `page`) stores as
  `post`. An options-page box includes back-compat `show_on` configs
  (`is_options_page_mb()`).
- For `options-page`, `object_id` is the option name, so it must be one of the
  box's own `options_page_keys()` — the same bound as
  `CMB2_Ajax::can_cache_for_options_page()` (see C5).

A mismatch is a 400 `WP_Error` (`cmb2_rest_invalid_object_type` /
`cmb2_rest_invalid_object_id`). It is request validation, not a permission, so
it sits outside the permission filters: a filter returning `true` does not make
an unregistered target valid. Code acting on the target afterwards (e.g. the
options-page `set()` in `modify_field_value()`) uses the validated values on the
box, not the raw request.

**Not staged (C3):** this check is on by default in the release that adds it.
A mismatched target was never a supported request: permission decisions
already assumed the registered type, an options-page key outside the box's own
keys has no capability to consult (C5), and those keys are fixed when the box is
registered (`init_options_mb()`), so the admin screen and REST always see the
same keys. No legitimate configuration relies on the old behavior, so there is
nothing to stage.

**Canonical example:** `CMB2_REST_Controller::initiate_rest_box()` →
`validate_request_object()` / `get_box_storage_types()`; pinned by the
`*_object_type_*` and `*_option_key` tests in
`tests/test-cmb-rest-controllers.php`.

**Blast radius:** every boxes/fields route (box read, fields collection, field
read/update/delete) passes through `initiate_rest_box()`. The core-route
`cmb2` field (`CMB2_REST::register_cmb2_fields()`) takes its object type from
the WordPress route, not the request, and is outside this check.

**Related:** C12 binds the request to the box's registered *type*; C4's object
gate binds the requested *id* to core's object visibility. C12 is request
validation (400, outside the filters); the object gate is a permission (before
the filters, which have final say).

## C13 — Object IDs read from the request are integers, as core reads them

**Rule:** when `CMB2::object_id()` has no ID set and falls back to the request,
it reads `user_id`, `c`, `tag_ID` and `post` as integers, the way WordPress core
reads the same keys on its own screens (`user-edit.php`/`profile.php`,
`comment.php` and `term.php` `absint()` them; `post.php` casts with `(int)`). A non-scalar value
(e.g. edit.php's bulk-action `post[]`) is 0, not `absint()`'s 1. The cast
happens before the `cmb2_set_object_id` filter, so filter callbacks receive the
integer. The options-page branch is not cast: its object ID is an option name,
already bounded to the box's own keys (C5, C12). `CMB2_Hookup::user_new_metabox()`
applies the same cast to its own `user_id` read.

The request ID also leaves CMB2 as markup: `CMB2_Type_Oembed::render()` writes
`object_id`/`object_type` into data attributes, and those go through
`esc_attr()` because `concat_attrs()` assembles pre-escaped values only (C10).
An ID set by code (the setter, `cmb2_get_metabox_form()`'s argument, or the
filter) is not cast and can be any string, so the renderer escapes regardless
of the source cast.

**Not staged (C3):** on by default in the release that adds it. Core renders
object `absint( $id )` for these keys, and the metadata API `absint()`s every
object ID before reading, so a non-numeric request ID already loaded the same
object's data. Keeping the raw string only made CMB2 disagree with the object
on screen. When the cast yields 0, the fallbacks match core: the user branch
falls back to the current user (what `profile.php` shows; `user-edit.php` dies
on 0, and `user-new.php` is excluded), and the post branch stays 0 rather than
taking the global post.

**Canonical example:** `CMB2::object_id()` → `request_object_id()`; pinned by
`tests/test-cmb-request-object-id.php`.

**Blast radius:** every admin and front-end render that relies on the request
fallback — user edit/profile/new-user screens, term edit, and
`cmb2_get_metabox_form()` called without an object ID. A numeric request ID is
now an `int` rather than a numeric string; no CMB2 code compares it strictly.
`absint()` keeps leading digits (`3f2a-uuid` → 3, `abc-slug` → 0). Core meta
storage is unaffected, since the metadata API already `absint()`s. The affected
case is custom storage via `cmb2_override_meta_*` callbacks that relied on a
non-numeric request ID: they now receive the integer core would use, so such
code should set the object ID explicitly. REST object IDs are a separate path
(C12).

## C14 — `0` and `'0'` are field values, not empties

**Rule:** code that decides whether a field value (or an entry of an array
value) is empty uses `CMB2_Utils::isempty()`, `notempty()` or
`filter_empty()`, never bare `empty()`, a truthiness check, or a callback-less
`array_filter()`. Those three treat only `null`, `''`, `false` and `array()` as
empty, so a user who saves `0` — a text value, a select or multicheck option
key — keeps it.

**Canonical examples:** `CMB2_Field::save_field()` (`isempty()` decides
update vs. remove); `CMB2::save_group_field()` (`filter_empty()` on group rows,
added in `dba5776e` "so group fields can have '0' as a value");
`CMB2_Field::sanitization_cb()` and `CMB2_Sanitize::_check_repeat()` for
repeatable fields; `CMB2_Sanitize::_is_empty_array()`, so a field whose only
entry is `'0'` is kept whatever the sanitizer (CMB2/CMB2#1535), unless the
type's own sanitizer drops it (`colorpicker`, `file_list`);
`CMB2_Types::repeatable_rows()`, so a saved `'0'` row is rendered on the edit
screen and survives the next save, while its hidden empty-row template is
rendered `disabled` (`data-cmb2-template`) so a `'0'` template value, such as
a select's first option key, is never submitted as a row; `CMB2_Sanitize::text_money()`, the one
deliberate exception: a non-repeatable `'0'` is still removed, never saved as
`'0.00'` (CMB2/CMB2#457, CMB2/CMB2#577), while a repeatable `'0'` entry is
formatted `'0.00'`. Pinned by the
`*_zero_*` and `*epoch_zero` tests in `tests/test-cmb-field.php`,
`test_repeatable_field_renders_zero_value_row`,
`test_repeatable_field_form_save_does_not_add_template_row` and
`test_text_money_field_value_update` in `tests/test-cmb-types.php`.

**Not staged (C3):** on by default in the release that fixes it, under C3's
"discards an explicit value" exception. Dropping a `0` the user typed is
silent data loss, and the group fix for the same bug shipped unstaged in
2.2.2 (`dba5776e`).

**Blast radius:** a kept `0` now reaches the field type's own sanitizer, which
may map it like any other invalid input: in a repeatable `text_url` it becomes
the field default (else a `false` entry), in `text_email` an `''` entry, in
`text_date_timestamp` timestamp `0`; a repeatable `text_money` entry formats
it as `'0.00'` (a non-repeatable `'0'` is still removed). A repeatable
`text_date_timestamp` / `text_datetime_timestamp` row that is epoch `0` is
kept on save, but `get_timestamp_format()` still renders `0` as blank, so an
admin re-save drops it again (not changed here: it affects every date field). `colorpicker`
and `file_list` still drop it. Custom `sanitization_cb` callbacks and
`cmb2_sanitize_{$type}` filters now receive `'0'` entries in repeatable
arrays, and `sanitization_cb => false` stores them. Hook counts and database
writes per save do not change.

## C15 — `escaped_value()` caches its first result, whatever `$func` asked for

**Rule:** `CMB2_Field::escaped_value( $func )` stores its first result in
`$field->escaped_value` and returns it on every later call, ignoring the
`$func` passed. A renderer that calls it with a non-escaping transform (e.g.
`'stripslashes'`) and then hands the field to another renderer that escapes
(e.g. `CMB2_Type_Textarea` with `'esc_textarea'`) must reset
`$field->escaped_value = null` in between. The cache is not keyed by `$func`
because `CMB2_Types::repeatable_rows()` assigns each row's escaped value to
that public property directly, and callers outside CMB2 may too.

**Canonical example:** `CMB2_Type_Wysiwyg::render()` reads the value with
`'stripslashes'` for `wp_editor()` (which escapes its own textarea), then, for
a field inside a group, resets the cache before `parent::render()` builds the
placeholder textarea. The group editor template's value slot is the escaped
`{{ data.value }}`, because `cmb2-wysiwyg.js` reads the placeholder with
`.val()`, which yields decoded text. Pinned by
`test_group_wysiwyg_placeholder_value_is_textarea_escaped`,
`test_group_wysiwyg_template_escapes_value_slot` and
`tests/playwright/group-wysiwyg.spec.js`.

**Blast radius:** grouped `wysiwyg` content now loads exactly as saved:
entities such as `&amp;` were decoded on load before (and saved decoded on the
next save), and a literal `</textarea>` ended the editor. Non-group `wysiwyg`
fields are unchanged.

## C16 — `cmb2-scripts` prints only after `CMB2_JS::enqueue()`, and its dependents wait for it

**Rule:** CMB2 JS can only print after `CMB2_JS::enqueue()` runs on
`admin_footer`/`wp_footer`. Fields add their script dependencies
(`CMB2_JS::add_dependencies()`) while they render, and `enqueue()` localizes
`cmb2_l10` from the fields' data. `CMB2_JS::register()` registers the handle
early (`admin_enqueue_scripts` and `wp_enqueue_scripts`, hooked in
`helper-functions.php`) so core's 6.9.1 unregistered-dependency check passes.
The hooks are not per-box (C1): a form can create its box while the content
renders, after the head has printed. An early registration is printable, so `hold_until_enqueued()`
filters `print_scripts_array` to drop `cmb2-scripts` and every script whose
dependency tree reaches it until `enqueue()` has run. Held scripts stay queued,
and the footer print picks them up. Hold at the print list, not with a one-shot
hook: the block editor screens fire `wp_print_scripts` from
`_wp_get_iframed_editor_assets()` before `admin_enqueue_scripts`, and a direct
`wp_print_scripts( $handle )` ignores groups. `enqueue()` writes the collected
dependencies onto CMB2's own early registration, because a second
`wp_enqueue_script()` with deps doesn't update an existing handle, and leaves a
handle another plugin registered first, or replaced after `register()`,
untouched and unheld: ownership is the registration object's identity, not a
flag.

**Canonical example:** `CMB2_JS::register()`, `hold_until_enqueued()` and
`enqueue()`. Pinned by `tests/test-cmb-js.php`, which drives the real
`print_head_scripts()` and `_wp_get_iframed_editor_assets()`. Firing
`wp_print_scripts` directly in a test skips core's `did_action()` guard and
hides the block-editor case.

**Blast radius:** a developer's script enqueued for the head with
`cmb2-scripts` as a dependency prints in the footer after it, which is where
core printed it before CMB2 registered the handle early. A dependent on a page
where `enqueue()` never runs (a front-end page with no CMB2 form) is never
printed, as before, but no longer triggers core's notice. Letting CMB2 JS print
before `enqueue()` breaks CMB2 fields on any page with such a script.

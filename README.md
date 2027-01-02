# drmn.ai for WordPress

This free plugin runs on your WordPress site. There is no mandatory drmn.ai fee or account. Your host, AI provider and optional integrations may charge. See [pricing](https://drmn.ai/pricing). Visitors get a chat and voice assistant. Chat uses xAI by default, or OpenAI, Google Gemini, Meta Muse, Anthropic Claude or another OpenAI-style API. Voice uses xAI by default, or OpenAI Realtime, Google Gemini Live, or Deepgram's Voice Agent API when **Voice provider** is `openai`, `gemini` or `deepgram`. Their personal AI agents get a Personal Agent Protocol endpoint on the same site, at `/.well-known/poppy.json`. With WooCommerce, a customer can connect their own agent to their account so it can look up that customer's orders. Lookup is read-only. Extra behavior (lead capture, signed-in orders, guest orders, live price, add to cart) is a capability an add-on can extend with `doorman_ai_register_capabilities`.

The assistant runs inside WordPress. It does not ship with a customer hostname, an API key, or a private server URL. Every key and every provider address comes from **Settings → drmn.ai**, or from a constant in `wp-config.php`. The default provider address is xAI's public API (`https://api.x.ai/v1`), which you can change.

[doorman-server](https://github.com/drmn-ai/drmn-ai-server) is the drmn.ai server for a site that does not run this plugin. It answers on its own host. The plugin handles visitor requests inside WordPress, including WordPress accounts and WooCommerce. Install guides for both are at [https://drmn.ai/docs](https://drmn.ai/docs).

## Requirements

| | |
|---|---|
| WordPress | 6.5 or later |
| PHP | 8.1 or later, with the OpenSSL extension for personal agents |
| HTTPS | Required for voice and for personal agents. Chat works without it. |
| Permalinks | Any structure other than Plain, for personal agents |
| Domain name | A real hostname, not a bare IP address, for personal agents |
| AI provider | An API key for xAI, OpenAI, Google Gemini, Meta Muse, Anthropic Claude, or another OpenAI-style chat completions API. Voice uses xAI by default, or OpenAI Realtime, Gemini Live, or Deepgram when that voice provider is selected. |
| Database | The WordPress database user must be allowed to create and alter tables |
| WooCommerce | Optional. Turns on read-only order lookup for a signed-in agent, and the deeper shop capability (guest order check, live price and stock, add to cart) |

## Install

drmn.ai is distributed as a GitHub Release. A copy for the wordpress.org plugin directory is built from the same code (see [Releasing](#releasing)); until it is listed there, GitHub Releases are the way to install it.

1. Download [doorman-ai.zip](https://github.com/drmn-ai/drmn-ai-wordpress/releases/latest/download/doorman-ai.zip).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**.
3. Choose the zip, click **Install Now**, then **Activate**.

The GitHub zip contains a single folder, `doorman-ai/`. Do not rename it: WordPress uses that folder name to recognize the plugin on later updates.

**Already using Doorman.ai? Back up your database before switching packages.** The GitHub and directory copies share settings, saved keys and visitor records. An older copy's **Delete** action can erase all of them, even if you have already activated drmn.ai. For a normal update, use the same package and choose **Replace current with uploaded**.

To switch from `doorman-ai/` to `drmn-ai/`, deactivate Doorman.ai, leave its files in place and activate drmn.ai. Check your settings and Inbox. Have your host move only the inactive folder outside the web root. Never use **Delete** on the old copy. The safeguard against older uninstallers requires the new plugin to be running. It cannot protect a site with both copies inactive, a network where the new plugin is not loaded, or a command that skips loading plugins.

If you already deleted the old plugin and see blank settings, avoid saving the form. Download a pre-deletion database backup and a current one. Compare on an isolated copy first. Settings live in the site's `doorman_ai_settings` option. Inbox records live in `doorman_ai_visitor_requests` and the site's `doormanai_leads` table. Check privacy and retention decisions before recovering records. The Admin preview has no backup of your provider keys.

A copy from before this updater cannot see those releases. Upload one zip that includes the updater and choose **Replace current with uploaded**. After that, WordPress checks [GitHub Releases](https://github.com/drmn-ai/drmn-ai-wordpress/releases) for a newer `doorman-ai.zip`. A new version shows the usual notice on the Plugins screen and on Dashboard → Updates, and updates with one click. **Enable auto-updates** on the Plugins screen uses WordPress's own updater. That check also runs during WP-Cron, so an automatic update can install when nobody is in wp-admin. Uploading a newer zip yourself still works. Settings and data are kept.

WordPress then opens **Settings → drmn.ai**. The **Settings** link on the Plugins screen goes to the same page.

## WordPress shortcuts

While signed in with permission to manage settings, open **drmn.ai** in the wp-admin sidebar or the WordPress toolbar. **Settings → drmn.ai** still opens the same page. The left navigation on that page includes **Inbox** with its open request count and **Data & privacy**. Choose **Chat widget** for the greeting, **House rules** for instructions, **Knowledge** for business facts and pages, **Models** for the chat provider, and **Voice** for voice settings. Switching between settings tabs keeps unsaved edits in the form. **Playground** takes you to the optional preview. Opening the menu never starts a test or connects your account.

## Try a draft in the Playground

The optional [Playground](https://app.drmn.ai/connect) uses a free drmn.ai account. On an HTTPS site, save your provider key and choose **Settings → drmn.ai → Open preview on drmn.ai**. Sign in with GitHub if prompted. Keep WordPress open. You can still run the plugin without signing in.

The connected dashboard mirrors the site menu. Knowledge lets you draft the Doorman name, instructions, business facts and page scope. Only the number of exclusions is shown. Edit the actual list in WordPress. Links to plugin settings and Playground tools reuse your original tab when available. Selecting a link does not run a test or save changes.

Check your setup, edit House rules or Knowledge, and test one reply at a time as a visitor or a personal agent. WordPress uses your AI provider, which may charge for each test. Use fictional questions. The connection shares selected fields and answers between tabs. Provider keys and visitor records stay out of the preview.

**Send draft to WordPress** returns the changes for review. **Apply draft to form** fills the fields. Only **Save Changes** in WordPress publishes them. See the [step-by-step guide](https://drmn.ai/docs/wordpress#admin) and [data details](https://drmn.ai/docs/data#wordpress-admin).

## Optional Mystery shopper

Choose **drmn.ai → Mystery shopper** in the WordPress sidebar to open the visitor profiles directly. Mystery shopper has its own free account connection. Under **Settings → drmn.ai → Mystery shopper**, connect with GitHub, compare the code, approve and return within ten minutes. Any site administrator with the manage_options capability can then run visits. Disconnect in the tab to remove the site link before uninstalling. [Manage the account](https://app.drmn.ai/wordpress) to revoke every link, including one left behind after an offline disconnect.

Choose one of four profiles, edit the goal and start a visit. Use fictional data. Your site runs two questions, two answers and a review with the saved chat model. This is a text simulation, including the personal agent profile. It uses public knowledge without customer tools, orders or live delivery. The separate limit is 100 AI steps per site per UTC day. Your provider can bill these calls and retries. Review the suggestions yourself. Nothing is published automatically.

WordPress keeps the current visit in an administrator-specific transient for up to 15 minutes. Save the report, clear the visit or replace it with another. The credential is stored as a site option. Protect the database and backups. The optional profile service receives a random credential and routine network metadata. It stores a connection fingerprint, numeric GitHub ID, creation time and confirmation status. No customer messages, AI keys, settings, test goals, transcripts or reports go to the profile library.

## Visitor inbox

If you require agreement in **Data & privacy**, the plugin checks the notice version for chat, voice sessions, visitor forms and call leads. A changed notice appears in the widget. The visitor can review it, agree and send again. Older widgets may ask the visitor to reload. Clear site and CDN page caches after upgrading. Agreement is per widget and creates no saved consent record. Calls already connected continue until they end.

Older plugin versions cannot enforce this setting. If you must downgrade, disable chat and voice before the downgrade and verify they remain disabled until you restore a compatible version.

Open **Settings → drmn.ai → Open inbox** to review the latest 50 visitor forms together with retained chat and voice leads. Existing items start open. **No email** shows open requests without a successful WordPress email handoff. Check connected forms and webhooks separately. Expand a request to read the details. Reply directly, then choose **Mark resolved**. Reopen it from **Resolved** if more work is needed.

The inbox is local. Status changes do not send messages or require a drmn.ai account. If you enable automatic cleanup in **Data & privacy**, marking a request resolved starts the retention period. Reopening it stops expiry.

## Visitor data

Website chat goes through WordPress to your configured provider. The browser can restore recent messages for 30 minutes in the same tab. There is no default permanent website chat archive. Voice uses the configured voice service. Personal agent history is stored in the WordPress database. Daily upkeep closes conversations after one idle day and removes closed ones after 90 days.

Open **Settings → drmn.ai → Data & privacy** to export a record as JSON or confirm permanent deletion. You can also choose **Manage visitor data** on a request in the Inbox. For a deleted personal agent conversation, the plugin keeps a hashed start identifier and deletion date for the normal 90-day retry window so a retry cannot recreate it. The marker contains no message or contact details.

**Take requests** attempts email delivery and keeps the latest 50 entries locally. **Lead capture** stores leads separately and supports CSV export of up to 5,000 recent entries. Check mail, webhook destinations, backups, integrations and your providers separately. Local deletion does not recall copies there. See [data and retention](https://drmn.ai/docs/data).

## Configuration

The main settings form saves to `doorman_ai_settings`. Privacy settings are stored separately in `doorman_ai_privacy`. You can keep the API key in `wp-config.php`. The form checks the settings nonce and the `manage_options` capability and sanitizes each field. Saving keeps the fields on every tab. The status checklist stays above the tabs and alerts stay below the form.

To keep the key out of the database, define one of these in `wp-config.php`. The settings page then hides the key field. The older name still works after the rename from Open Concierge.

```php
define( 'DOORMAN_AI_API_KEY', 'your-key' );
// define( 'OPEN_CONCIERGE_API_KEY', 'your-key' );
```

The Deepgram voice key has its own constant. When it is defined, the Deepgram key field is hidden. Chat still uses the constant above.

```php
define( 'DOORMAN_AI_DEEPGRAM_API_KEY', 'your-deepgram-key' );
```

### AI provider

**Anthropic Claude** uses the [Messages API](https://platform.claude.com/docs/en/api/messages/create) with your Anthropic key. Choose Haiku 5.5 (preset), Sonnet 5.5 or Opus 5.5 in **Models**. Enter a fresh key for the new provider or update the key in wp-config.php and confirm the host change. Anthropic processes chat, personal agent requests and any optional shopper tests using that provider. Choose OpenAI, Gemini or Deepgram with its own key for voice, or disable voice.

**Meta Muse** uses [Meta Model API](https://dev.meta.ai/docs/models) at `https://api.meta.ai/v1` for chat and personal agents. Choose Spark 1.3 (the preset), Spark 1.2 or 1.1, Ember 1.1 or 1.0, or Wonder 1.0. These choices ship with the plugin. Enter a new key when changing providers. If you use wp-config.php, switch in this order so neither key reaches the other provider: remove the `DOORMAN_AI_API_KEY` line (and the older `OPEN_CONCIERGE_API_KEY` line, if there is one), choose the new provider and save (tick **Remove the saved key** if one is saved), check that the settings page now shows the new provider, then add the new key to wp-config.php. While no chat key is set, chat and the chat check send nothing. You can instead edit wp-config.php first and confirm the change on the next save, but until that save, chat, personal agents and the settings page's provider check still use the old address with the new key. Confirming clears any key saved on the settings screen, so keep a copy if you might switch back. Choose OpenAI, Gemini or Deepgram separately for voice, or leave voice off.

These fields are on the **Models** tab, under **Chat & personal agents**. Turning off **Enable chat** keeps these fields visible, so you can set up the provider before you turn chat back on. The values stay saved.

| Setting | Default | What it does |
|---|---|---|
| Chat provider | xAI when the address is `https://api.x.ai/v1` | `xAI (Grok)`, `OpenAI`, `Google Gemini`, `Meta Muse`, `Anthropic Claude`, or `Custom OpenAI-compatible`. Choosing a preset fills the chat model and the API address with that provider's documented default. Gemini chat uses Google's OpenAI-compatible address, `https://generativelanguage.googleapis.com/v1beta/openai`. Custom opens **Advanced** so you can paste another address. A saved address that is not one of those presets opens as Custom. |
| API key | empty | The chat provider key. Stored in the database, or read from `DOORMAN_AI_API_KEY`. The field shows only the last four characters after it is saved. The link next to it opens the selected provider's console. With Voice provider set to xAI, this key also powers voice. |
| Chat model | `grok-4.7` | A documented model for the selected provider, then any newer ones the provider lists (refreshed daily), or **Custom…** for any other id. xAI's default is `grok-4.7`. OpenAI's default is `gpt-6.2-sol` (also `gpt-6.3-astra`, `gpt-6-luna`, `gpt-5.5`, `gpt-5.4-mini`). Gemini's default is `gemini-3.8-flash` (also `gemini-3.5-flash-lite`, `gemini-4-argon`). A saved id that is not in the list is shown as Custom and is not rewritten. |
| API address | `https://api.x.ai/v1` | Under **Advanced**. Filled in for xAI, OpenAI, Gemini, Meta Muse and Anthropic Claude. Any other HTTPS address is an OpenAI-style `POST {address}/chat/completions` endpoint. xAI voice needs `https://api.x.ai/v1`. An empty address is saved as the xAI default. |

### Chat widget, House rules and Knowledge

Set the greeting, color, position and `#doorman-chat` links under **Chat widget**. Use **House rules** to write instructions.

Under **Knowledge**, set the **Doorman name** and choose what the assistant reads.

- **About your business:** services, prices, where you work, in person or online, how to book, common questions. The assistant reads it first and prefers it over the pages.
- **Pages the assistant reads:** every published page, or only the pages in your menus. The home page, the blog page, posts and products are always read.
- **Pages to skip:** one page id, address or path per line.

Theme demo pages with placeholder text (lorem ipsum) and empty pages are always skipped.

### On your website

| Setting | Default | What it does |
|---|---|---|
| Chat | on | Shows the chat assistant to visitors. |
| Voice | on | Lets visitors talk to the assistant. Shown only over HTTPS, when the selected voice provider is ready. When the visitor says goodbye, the assistant says goodbye too and the call ends by itself 3 seconds after it finishes speaking. If the visitor speaks or types again before then, the call stays open. |
| Doorman name | empty | On **Knowledge**. Shown in the widget and to personal agents. Without it, the widget is titled "*site name* assistant". |
| Greeting | empty | First message in the widget. Without it: "Hi! Ask me anything about *site name*." Deepgram also speaks it at the start of a call, or "Hi! How can I help you with *site name*?" when it is empty. Capped at 500 characters. |
| Instructions | empty | Tone, hours, what to recommend, what never to say. The assistant already answers from public pages, posts, and products. |
| Color | `#1f2937` | Widget color, and the main button on the sign-in pages. |
| Widget position | Bottom right | Bottom right, bottom left, bottom center, middle right, or middle left. On a narrow screen the middle positions drop to the bottom of that side. |
| Invite | off | A short line in a bubble next to the chat button, shown a few seconds after a visitor arrives, once per visit (per browser tab). A tap on it opens the chat; its × hides it. It never shows while the chat is open, and not on a visit that already opened the chat. |
| Invite text | empty | One line, up to 160 characters. Without it: "Hi! Questions about *site name*? I can help." |
| Invite delay | 5 | Seconds after the page opens, from 0 to 120. |
| Voice provider | `xai` | `xai`, `openai`, `gemini` or `deepgram`. xAI is the default. Existing installs stay on xAI with no migration. Only the selected provider's fields show. |
| OpenAI API key / Gemini API key | empty | Only when voice is on OpenAI or Gemini while Text Chat is on another provider. With chat on the same provider, voice uses the chat key. Or read from `DOORMAN_AI_OPENAI_API_KEY` / `DOORMAN_AI_GEMINI_API_KEY`. Never sent to the browser. |
| Voice, Voice model (OpenAI) | `marin`, `gpt-realtime-2.1` | OpenAI Realtime voices (`marin`, `cedar`, `alloy`, `ash`, `ballad`, `coral`, `echo`, `sage`, `shimmer`, `verse`) and models (`gpt-realtime-2.1`, `gpt-realtime-2.1-mini`, `gpt-realtime-1.5`), plus new Realtime models OpenAI lists. OpenAI publishes no voice list, so the voices come with the plugin. **Play** reads a short sample with the OpenAI key. Custom keeps any other id. |
| Voice, Voice model (Gemini) | `Kore`, `gemini-3.8-live` | Gemini's 30 prebuilt voices, and `gemini-3.8-live` or `gemini-3.8-live-extended-thinking`, plus new voices and Live models Gemini lists. **Play** reads a short sample with the Gemini key. Custom keeps any other name or id. |
| Voice | `eve` | xAI voice. The list is `eve`, `ara`, `rex`, `sal`, and `leo`, with a short tone for each, plus any voice xAI lists. **Play** reads a short sample with the xAI key. Custom keeps any other name. |
| Voice model | `grok-voice-latest` | xAI voice model. `grok-voice-latest` is the default. `grok-voice-3.0` is also listed, with any newer voice model xAI lists. Custom keeps any other id. |
| Deepgram API key | empty | Used only to mint a short-lived voice token. Stored unchanged in the database, and masked in the settings field. Or read from `DOORMAN_AI_DEEPGRAM_API_KEY`. Never sent to the browser. |
| Speech model | `nova-3` | Deepgram speech-to-text. The list is `nova-3` (the default), `nova-2`, and `flux-general-en`, plus the streaming English models Deepgram lists. A Flux model uses the v2 API. Custom keeps any other id. |
| Think provider | `open_ai` | Who answers during a Deepgram call. `open_ai`, `anthropic`, `google`, `groq`, and `nvidia` are Deepgram-managed. `deepgram` uses a Deepgram model. |
| Think model | `gpt-6-luna` | Documented models for the think provider, plus the ones Deepgram lists as managed. Changing the provider selects its default: `gpt-6-luna` for OpenAI, `claude-haiku-4-5` for Anthropic, `gemini-3.5-flash` for Google, `openai/gpt-oss-20b` for Groq, `nvidia/nemotron-3.5-lightning-30b-a3b` for NVIDIA, and `think-fast` for Deepgram. Custom keeps any other id. |
| Speak voice | `aura-2-thalia-en` | The Aura-2 voices (`aura-2-andromeda-en`, `aura-2-apollo-en` and more), then Deepgram's 126 English Flux voices: the featured American ones first (`flux-jordan-en`, `flux-cole-en`, `flux-cliff-en`, then `flux-sienna-en`, `flux-jess-en`, `flux-heather-en`, `flux-hannah-en`), then the other American voices, then the other accents. Voices Deepgram lists later are added. A Flux voice uses the v2 API. **Play** plays Deepgram's recording of the voice when it published one, and otherwise reads a short sample with the Deepgram key. Custom keeps any other Deepgram voice id. |
| Voice region | Global | Which Deepgram Voice Agent socket the browser opens. The token is still minted at `https://api.deepgram.com/v1/auth/grant`. |
| Custom model address | empty | Under **Advanced** on **Voice**. Optional OpenAI-compatible chat completions URL. Leave empty to use the managed model. Deepgram calls the address without your chat API key, so use a managed model when the address needs that key. A Deepgram think provider ignores this address. The section opens on its own when an address is already saved. |

OpenAI shuts down `gpt-4o-mini`, `gpt-4.1-mini`, `gpt-4o` and `gpt-4.1` on January 14, 2027. From that UTC date, a site still set to one of them, with OpenAI as the think provider and no custom model address, sends `gpt-6-luna`, OpenAI's named replacement, which Deepgram also manages. The saved setting stays as it is, and the list marks those models with the date. Pick another model to choose for yourself, and try a call before then.

Model and voice lists refresh from each provider once a day, for the providers whose key is saved (xAI with the chat key when chat is on xAI; OpenAI and Gemini with their voice key or the chat key; Deepgram with its key). New models and voices appear after the documented ones. If a provider can't be reached, the list from before stays, and the bundled list is always there. **Models** shows when the lists were last refreshed and has a **Refresh now** link. Opening the settings page also queues a refresh for WordPress's scheduler when a key changed or the lists are more than a day old. A sample from **Play** is kept for a week for xAI, Gemini and Deepgram. An OpenAI sample is generated by Realtime and the last completed voice sample can be replayed on the same settings page without another provider call; reloading the page or sampling a different voice may generate another billable sample.

For an official OpenAI, xAI or Gemini chat endpoint, **Models** warns if the saved model previously appeared for that key but disappears from a complete model list. A failed, empty or paginated refresh cannot create a warning. This is an availability hint, not proof of retirement; it never changes the saved model. Custom endpoints and voice models do not use this check.

Before going back to a plugin version without OpenAI and Gemini voice, set **Voice provider** back to xAI or Deepgram, or turn voice off. Older versions read an unknown voice provider as xAI. After switching to OpenAI or Gemini, a page that was already open still runs the old widget until it is reloaded, so its next call can fail once.

**Deepgram regions.** The browser opens one of these Voice Agent sockets. The token is still minted at `https://api.deepgram.com/v1/auth/grant`.

| Region | WebSocket |
|---|---|
| Global | `wss://agent.deepgram.com/v1/agent/converse` |
| United States | `wss://api.us.deepgram.com/v1/agent/converse` |
| European Union | `wss://api.eu.deepgram.com/v1/agent/converse` |
| Australia | `wss://api.au.deepgram.com/v1/agent/converse` |
| India | `wss://api.in.deepgram.com/v1/agent/converse` |

### Booking and requests

Open **Personal agents** to manage agent access and visitor requests.

| Setting | Default | What it does |
|---|---|---|
| Booking calendar | empty | The https address of a booking page, such as a Google Calendar appointment schedule, Calendly, or Cal.com. When a visitor wants to book, the chat shows a button that opens it in a new tab, and they pick an open time there. Personal agents get the address in text. Voice mentions the calendar without reading out the address. The assistant never books or holds a time. |
| Booking button | Pick a time | The button's words. |
| Take requests | off | The assistant can pass a visitor's request to you by email. It opens a short form in the chat, filled in with what the visitor already said: name, email or phone, what it's about, when suits them, and notes. The visitor checks it and taps Send request, which posts to `POST /wp-json/doorman-ai/v1/request`. Three requests per visitor and 30 per site a day. Requests are also listed below the settings form. |
| Send requests to | admin email | Where request emails go. |
| What to ask for | empty | What the assistant fills in from the chat, and the hint in the form's "What it's about" box. |

To book in the chat instead of sending visitors to a booking page, turn on the **Book appointments in the chat (Google Calendar)** capability under **Settings → drmn.ai → Integrations**. The assistant offers open times from your calendar and books the one the visitor picks. The booking page and the request form stay as fallbacks. Follow the [Google Calendar setup guide](docs/install.md#9-book-appointments-in-the-chat-optional).

A page can override the position with the `doorman_ai_widget_position` filter. Any link to `#doorman-chat`, or any element with the class `doorman-ai-open`, opens the chat.

**Showing things on the page.** During a call, the assistant can show the visitor what it is talking about: scroll to a section, switch a tab, or put a link to another page of the site in the chat panel for them to tap, while the call goes on. Ask "how do I install on Wix?" and the link to that guide appears. It never reads a web address aloud. The widget finds what it can show on the page it is on: sections and headings with an `id`, tabs and toggle buttons in a labelled group, and links to the site's other pages, up to 40. It never leaves the site, never presses a form's buttons, and scrolls without animation when the visitor has asked for reduced motion. See [docs/show-on-page.md](docs/show-on-page.md) to name your own targets or turn it off.

### For personal AI agents

| Setting | Default | What it does |
|---|---|---|
| Personal Agent Protocol | on | Publishes `/.well-known/poppy.json` and the conversation endpoint so agents can find the site and ask questions. |
| Account sign-in | on | Lets a visitor connect their agent to their WordPress account. With WooCommerce, that agent can read the account's own orders. Agents cannot change, cancel, or place orders. |
| What the assistant can help with | empty | Published in `poppy.json` so agents can decide whether to ask. |
| When an agent asks for a person | empty | There is no live handoff. The assistant says this instead. Visitors in the chat can leave a lead through the lead capture capability. |
| Blocked agents | empty | One host per line. Requests from those agents are refused. |

### Spending limits

| Setting | Default | What it does |
|---|---|---|
| Replies per day | 500 | Chat and agent replies combined. After this, the assistant says it is done for the day. |
| Longest reply (tokens) | 1500 | Cap on one chat or agent reply. 0 means no cap. With xAI, Grok also reasons at low effort. |
| Voice calls per day | 40 | Across all visitors. Counts reset at midnight UTC. |
| Minutes per voice call | 5 | Between 1 and 25. The widget ends the call after this long. |

The Status checklist at the top of the settings page reports HTTPS, permalinks, the discovery file, a test question to the chat provider (kept for 10 minutes), voice, the database tables, how many replies were used today, and the prompt cache for the last 7 days. With xAI, a Voice row appears only when voice is on, a chat key is saved, and the API host is not `api.x.ai`. The check compares the host only, so a saved key with voice on and `https://api.x.ai/v2` still leaves the Voice row absent. When xAI voice is ready, that row is absent. With Deepgram, a Voice row appears whenever voice is on. It caches the grant result for 10 minutes, and only for the key that was tested. Saving the settings runs the grant again. Each voice session still requests a new token. The row stays red until the key is accepted and the site uses HTTPS. A custom model address is not part of that check.

A Deepgram call uses one WebSocket. The server mints a JWT at `POST https://api.deepgram.com/v1/auth/grant` (`Authorization: Token`, 30 second TTL, usage::write for the core voice APIs). The browser connects to the regional socket with the `bearer` subprotocol and that token. The session then outlives the 30 second token. It sends a Settings message: 24 kHz linear16 audio in both directions (the same PCM the widget records and plays), the speech model, the think provider with the voice system prompt and the same tools as an xAI call, the speak voice, and a greeting. The widget plays binary audio frames, stops playback when the visitor barges in, shows transcripts, sends `KeepAlive` while muted, and answers `FunctionCallRequest` with `FunctionCallResponse`. Mute, the call-length cap, and tool calls work for both providers. Text chat is unchanged.

### Capabilities

Each extra behavior is a capability: its own module, with its own on/off switch, under **Settings → drmn.ai → Integrations**. Expand the feature in its card to change its settings. An add-on plugin registers another one on `doorman_ai_register_capabilities` with the same interface. See [Capabilities](docs/capabilities.md).

| Capability | Default | What it does |
|---|---|---|
| Signed-in order lookup | On when WooCommerce is active | The existing read-only order lookup for a personal agent connected to a customer account. Turning it off removes `orders:read` and leaves account sign-in on. |
| Lead capture and human handoff | On | When the assistant cannot answer, or a visitor asks for a person, a quote, or a follow-up, it collects a name, an email, and a short summary, and only sends them after the visitor confirms. Leads are stored, emailed (to the address you set, or the admin email), and can be forwarded to a webhook or to Contact Form 7, WPForms, Gravity Forms, or Fluent Forms. |
| Deeper WooCommerce | On when WooCommerce is active | In chat and voice: check one order by order number and billing email (both must match; a wrong email looks the same as an unknown order), look up live price, sale price, stock, and variations, and show a one-click add-to-cart button. |
| Book appointments in the chat (Google Calendar) | Off | [Connect Google Calendar](docs/install.md#9-book-appointments-in-the-chat-optional) to offer open times and book the time the visitor chooses. |

Lead capture allows 5 leads per visitor and 50 for the whole site each day. Guest order lookup allows 8 checks per visitor every 10 minutes.

Longer guides: [Installing drmn.ai](docs/install.md), [WooCommerce order lookup](docs/woocommerce.md), and [Capabilities](docs/capabilities.md).

## How this relates to doorman-server

[doorman-server](https://github.com/drmn-ai/drmn-ai-server) is the drmn.ai server for a site that does not run this plugin. One deployment can answer for several sites, each on its own subdomain, with pages read from the site's sitemap. It does not sign visitors in and it does not read orders.

This plugin is the same assistant inside WordPress. It reads the site's own public content, serves the discovery file on the site's own host, and can use WordPress accounts and WooCommerce. It calls the AI provider you configure. It does not call doorman-server, and doorman-server does not call this plugin.

Both are documented at [https://drmn.ai/docs](https://drmn.ai/docs).

## Development

```sh
php -l drmn-ai.php          # and the other PHP files
php tests/run.php              # core unit tests, no WordPress
composer install && vendor/bin/phpunit   # settings tabs, provider catalog, Admin sanitizing, and GitHub release updates
node tests/widget-links.test.mjs  # how the chat widget cuts links out of replies
node tests/widget-cart.test.mjs   # the add-to-cart payload the widget posts
node tests/widget-window.test.mjs # how the widget trims a long chat
node tests/widget-voice.test.mjs  # xAI and Deepgram voice protocol helpers
node tests/widget-providers.test.mjs  # OpenAI (WebRTC) and Gemini Live helpers
node tests/widget-hangup.test.mjs # ending a voice call after the goodbye
node tests/widget-composer.test.mjs # composer layout while a voice call is up
node tests/widget-page-actions.test.mjs # what the assistant can show on the page (page checks need jsdom)
node tests/widget-pages.test.mjs # opening another page in the same tab and keeping the conversation (needs jsdom)
```

`php tests/wordpress/run.php /path/to/wordpress` runs the database tests against a throwaway WordPress with drmn.ai active. `tests/e2e/` and `tests/woocommerce/orders.php` need that kind of site too. See [docs/TESTING.md](docs/TESTING.md).

`scripts/build-zip.sh` writes `doorman-ai.zip` in the repository root. It checks that the plugin header, `DOORMAN_AI_VERSION`, and the readme.txt Stable tag are the same version, and that the zip has a single top-level `doorman-ai/` folder. The zip leaves out `.git`, `.github`, `tests`, `docs`, `scripts`, `node_modules`, `CLA.md`, and `CONTRIBUTING.md`.

`scripts/build-zip.sh --wporg` writes `drmn-ai.zip`, the WordPress.org package with entry point `drmn-ai/drmn-ai.php`. See [switching builds](docs/install.md#1-choose-one-distribution) before changing update channels. WordPress.org delivers that copy's updates, so it leaves out `src/WordPress/GithubUpdater.php`, the `Update URI` header, the code between the `github-release:start` and `github-release:end` markers in `src/WordPress/Plugin.php`, and the readme paragraph about GitHub updates. It refuses to finish if any of them is left.

## Releasing

1. Set the same version in three places: the `Version` header in `drmn-ai.php`, the `DOORMAN_AI_VERSION` constant, and `Stable tag` in `readme.txt`.
2. Tag that version and push the tag. The tag must be `v` plus the version, for example `v0.3.11`.

```sh
git tag v0.3.11
git push origin v0.3.11
```

The [Release workflow](.github/workflows/release.yml) runs on every tag that starts with `v`. It refuses the tag when it does not match those three version strings, builds `doorman-ai.zip` and `drmn-ai.zip`, and attaches both to a GitHub Release.

The stable download URL is:

https://github.com/drmn-ai/drmn-ai-wordpress/releases/latest/download/doorman-ai.zip

## Security

Report a vulnerability through [GitHub private security advisories](https://github.com/drmn-ai/drmn-ai-wordpress/security/advisories/new). Please do not open a public issue for a security problem.

The chat API key, the OpenAI and Gemini voice keys, and the Deepgram API key are administrator settings. They are not included in the voice session. OpenAI voice gets a client secret that lasts two minutes and already carries the model and voice. Gemini voice gets a single-use token that must start its session within a minute and lasts the call plus a minute; it is not locked to a setup, because the widget adds its own tools to the setup it sends. The session returns a short-lived Deepgram token. Deepgram's grant API issues that token with `usage::write` for its core voice APIs and does not offer a Voice Agent-only credential. It lasts 30 seconds and is checked against the site's limits when it is minted. A custom model address is a URL only. Admin saves require `manage_options` and the settings nonce. The sign-in and disconnect forms require a logged-in user and a nonce, and a person can disconnect only their own grants. Direct requests for a plugin PHP file stop at the `ABSPATH` guard. `Update URI` points at this repository so WordPress does not offer an update from WordPress.org for this slug. Installed sites ask GitHub Releases for `doorman-ai.zip` and update through WordPress, including auto-updates during WP-Cron. The request sends the plugin version and the site address in the User-Agent, and not the API keys or visitor conversations.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Outside contributors sign the [Contributor License Agreement](CLA.md) once, by commenting on their first pull request, so their changes can also be ported to the Apache-licensed doorman-server.

## License

Copyright (C) 2026 Arnaud Budkiewicz.

The plugin is free software, licensed under [GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html). See [LICENSE](LICENSE).

The plugin bundles no third-party libraries. Signatures from personal agents (ES256 and PS384) are checked with PHP's OpenSSL extension.

=== Doorman.ai ===
Contributors: arnaudbudkiewicz
Tags: chatbot, voice, ai, agents, assistant
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A chat and voice assistant for your visitors, and a Personal Agent Protocol endpoint for their AI agents.

== Description ==

Doorman.ai gives your site a concierge desk that is open to people and to their AI agents.

* Chat for visitors, answered from your pages, posts, and products.
* Voice for visitors. Voice provider is xAI (the default), OpenAI Realtime, Google Gemini Live, or Deepgram's Voice Agent API. Chat stays on the provider you configure, and a call picks up what the visitor typed before it. OpenAI and Gemini voice use the chat key when chat is on the same provider, or a key of their own (DOORMAN_AI_OPENAI_API_KEY or DOORMAN_AI_GEMINI_API_KEY in wp-config.php). A Deepgram key is saved on the settings page (masked after save) or set as DOORMAN_AI_DEEPGRAM_API_KEY in wp-config.php. The browser only receives a short-lived token. Voice region is Global, United States, European Union, Australia, or India.
* A choice of where the chat button sits: bottom right (the default), bottom left, bottom center, middle right, or middle left.
* A Personal Agent Protocol endpoint, so a person's AI agent can find your site and ask its assistant questions.
* Account sign-in for AI agents: a customer can connect their agent to their account, and the assistant then answers questions about their own orders (status, items, totals, shipping, and tracking) with WooCommerce. Read-only: agents can't change, cancel, or place orders.
* Find Capabilities under Settings → Doorman.ai → Integrations. You can enable Google Calendar booking or adjust signed-in order lookup, lead capture and human handoff (a name, an email, and a short summary, sent only after the visitor confirms), and, with WooCommerce, Deeper WooCommerce (guest order check by order number and billing email, live price, stock, and variations, and a one-click add to cart). An add-on registers another capability with the doorman_ai_register_capabilities hook.

Install, activate, paste an API key. The plugin is free. No mandatory Doorman fees. Your host and AI provider may charge. Voice is optional.

* Mystery shopper is optional. Connect a free drmn.ai account with GitHub under Settings → Doorman.ai → Mystery shopper. Match the code and return within ten minutes. Pick a profile and run a two-question visit with your saved model. Save or clear the report. Other local plugin features work without an account.
* Optional Doorman Admin preview. Open it from Settings → Doorman.ai for guided setup, usage, integrations and a text Playground. Only saving the form in WordPress publishes a draft.
* Follow up in Settings → Doorman.ai → Open inbox. Choose Manage visitor data to export JSON or confirm deletion in Data & privacy. WordPress keeps the latest 50 visitor forms and attempts email delivery. Leads have a separate CSV export. Local deletion does not affect email, other services or backups.

Copyright (C) 2026 Arnaud Budkiewicz.

== Installation ==

1. In WordPress, go to Plugins → Add New, search for Doorman.ai, and click Install Now, then Activate.
2. Open Settings → Doorman.ai and paste an API key from your AI provider: xAI, OpenAI, Anthropic, Meta or Google Gemini. A key can also be set in wp-config.php, for example define( 'DOORMAN_AI_API_KEY', 'your-key-here' );
3. The Status checklist at the top of the settings page shows whether the assistant answers. The chat button then appears on your site.
4. Optional: turn on voice, choose a voice provider, and turn on the capabilities you want under Integrations.

Personal agents sign their requests, and the plugin checks those signatures with PHP's OpenSSL extension, which almost every host has. The Status checklist says so if yours doesn't.

== Frequently Asked Questions ==

= Does Doorman.ai cost anything? =

The plugin is free. Your AI provider bills you for the questions it answers, on your own account. Settings → Doorman.ai has a daily limit on replies and voice calls, and a cap on reply length, so you control what it can spend.

= What is the Personal Agent Protocol? =

An open way for a person's own AI agent to find a business, sign its person in, and ask questions. Doorman.ai publishes /.well-known/poppy.json on your site and answers agents there.

= Can an AI agent change or place orders? =

No. With WooCommerce, an agent that a customer connected can read that customer's own orders. It can't change, cancel, or place them.

= What happens when my AI provider stops answering? =

The site's administrators get an email and a notice in wp-admin, and visitors see a clear message that the assistant is unavailable. The plugin checks again every hour.

= Where is visitor data kept? =

On your own site. Settings → Doorman.ai → Open inbox lists visitor requests and leads, and Data & privacy exports or deletes them.

== Screenshots ==

1. Settings → Doorman.ai, with the chat and voice providers.
2. The Status checklist on the settings page.
3. The notice administrators see when the AI provider stops answering.
4. The alert log at the bottom of the settings page.

== Using Doorman Admin ==

1. On an HTTPS site, save your chat provider key in Settings → Doorman.ai. Choose Open Doorman Admin. Keep the settings tab open.
2. Continue with GitHub if asked. Return to the Admin tab opened by WordPress. Check the site address.
3. Edit House rules or Knowledge. In the Playground choose Human visitor or Personal agent and Test draft. Use fictional details.
4. Select Send draft to WordPress. Review the changes in the original tab. Apply draft to form fills in the fields. Save Changes publishes them. Reload before saving to discard the edits.

Admin and Mystery shopper are separate opt-ins. Local settings, visitor features and the Inbox work without a drmn.ai account.

== External services ==

Optional Doorman Admin opens https://app.drmn.ai/connect only when requested. GitHub authenticates you when you choose Continue with GitHub. Sign-in alone grants no website access. Admin handles an account identifier and normal network metadata. The two tabs share settings, business facts, model name, integration status, usage totals and test answers in memory for up to 30 minutes. API keys and visitor records stay out of this connection. WordPress sends draft tests and site context to your chosen AI provider. Charges may apply. You can choose to save a shortcut to your public site address in this browser. Choose Forget to remove it. See https://drmn.ai/docs/data#wordpress-admin.

Optional Mystery shopper uses https://app.drmn.ai/wordpress to connect with GitHub and fetch profiles. Only after you opt in, the plugin sends a random credential for connection checks, profile requests and disconnect. The service stores a numeric GitHub ID, connection fingerprint, creation time and confirmation status. Network requests can reveal IP addresses. Disconnect before uninstalling or remove the account at the link above. The profile service receives no AI key, site settings, visitor messages, goals, test transcript or report. Your AI provider processes the five test steps and may bill you. The current visit is available locally for up to 15 minutes per administrator. See https://drmn.ai/docs/data for data handling and https://drmn.ai/pricing for costs.

This plugin sends data to the AI provider you configure, by default xAI (https://x.ai).

* When a visitor or a personal agent asks a question, the conversation and matching text from your public pages are sent to the provider's chat API to write a reply.
* When a visitor starts a voice call with xAI, your server asks xAI for a short-lived token, and the visitor's browser then sends microphone audio directly to xAI.
* When Voice provider is OpenAI (https://openai.com), your server asks OpenAI for a short-lived client secret at https://api.openai.com/v1/realtime/client_secrets, sending the voice instructions (which include your site information) and tools. The visitor's browser then connects to OpenAI over WebRTC (https://api.openai.com/v1/realtime/calls) and sends microphone audio and any text typed during the call there. OpenAI transcribes what the visitor says.
* When Voice provider is Gemini (https://ai.google.dev), your server asks Google for a single-use token at https://generativelanguage.googleapis.com/v1beta/auth_tokens. The visitor's browser then opens the Gemini Live WebSocket and sends the voice instructions, tools, microphone audio and any text typed during the call there. Gemini transcribes what the visitor says.
* Choosing Anthropic Claude sends messages, site instructions, relevant content and tool results to https://api.anthropic.com/v1/messages using your own Anthropic API key. Usage fees and Anthropic's terms apply. See https://www.anthropic.com/legal/commercial-terms for Anthropic's terms and https://www.anthropic.com/legal/privacy for its privacy policy. Voice uses a separate provider.
* When Chat provider is Meta Muse, chat and agent messages, instructions, relevant site content and tool results go to https://api.meta.ai/v1/chat/completions with your own Meta key. See https://dev.meta.ai/ for service terms and model access, and https://www.facebook.com/privacy/policy/ for Meta's privacy policy. For voice, select a separate provider with its own key.
* When Chat provider is Google Gemini, chat questions go to Google's OpenAI-compatible address, https://generativelanguage.googleapis.com/v1beta/openai.
* Chat and voice share the conversation. When a visitor starts a call after typing, the last few typed messages and replies (up to about 1,500 characters) go to the voice provider with the call. When they type after a call, the lines said on the call go to the chat provider with the next question. If chat and voice use different providers, each one receives what was said through the other.
* When Voice provider is Vapi (https://vapi.ai), your server creates one web call per visitor at https://api.vapi.ai/call with your Vapi private key, sending the site instructions, the greeting, the chosen language model and voice, and the call's length. Recording, logging and transcripts are turned off for the call. The visitor's browser then connects to the call's WebSocket address on vapi.ai and sends microphone audio there. The settings page checks the key by reading one assistant at https://api.vapi.ai/assistant, which creates no call. See https://vapi.ai/terms-of-service and https://vapi.ai/privacy.
* When Voice provider is Deepgram (https://deepgram.com), your server asks Deepgram for a short-lived token at https://api.deepgram.com/v1/auth/grant with Authorization: Token. The Deepgram API key stays on the server. The visitor's browser then connects to the Voice Agent WebSocket for the region you chose (global wss://agent.deepgram.com/v1/agent/converse, or the United States, European Union, Australia, or India endpoint) and sends microphone audio there. Chat still uses the AI provider configured above. The chat API key is not included in the voice session. A custom model address, if set, is a URL only.

See https://x.ai for xAI's terms of service and privacy policy, https://openai.com/policies for OpenAI's, https://ai.google.dev/gemini-api/terms for the Gemini API's, and https://deepgram.com for Deepgram's.

Once a day, WP-Cron asks each provider whose key is saved for its current list of models and voices, with that key, so the settings page can offer new ones. The request sends nothing else. On the settings page, Play next to a voice asks that provider to read one short sample sentence in that voice, with the site's key. Samples are kept for a week.

Google Calendar booking is off until you connect a calendar under Settings → Doorman.ai → Integrations, with an OAuth client you create in Google Cloud. Signing in goes through https://accounts.google.com and https://oauth2.googleapis.com. While a visitor books, the plugin asks https://www.googleapis.com/calendar/v3/ for the calendar's busy times (never what the events are), and after the visitor confirms, adds an event with their name, email and the details they gave, and invites them. See https://policies.google.com/terms and https://policies.google.com/privacy.

When a personal agent contacts your site, the plugin fetches that agent's public identity document and keys from the address the agent gives, to verify its requests.

To look for a new version of this plugin, the site asks https://api.github.com/repos/drmn-ai/drmn-ai-wordpress/releases/latest and, when you update, downloads doorman-ai.zip from that GitHub release. The request sends the plugin version and your site address in the User-Agent. It does not send API keys, visitor conversations, or account data. See https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement for GitHub's privacy statement.

When a customer connects their AI agent to their account, the assistant's replies to that agent are written with the customer's name, email address, and recent orders, which are sent to your AI provider with the question. That account context is sent only for a customer who connected an agent. A visitor who has not connected an agent can still check one order in the chat or on a voice call, with Deeper WooCommerce, by giving its number and the billing email. A successful check sends a limited summary (the items, total, shipping summary, and tracking) to the provider that is answering, including Deepgram when that is the voice provider. It does not include the billing email, phone, or street address.

== Connecting an AI agent to an account ==

When an agent needs a customer's account, it sends them to a page on your site (/doorman-ai/authorize, or /doorman-ai/device with a short code). The customer signs in to your site as usual, sees which agent is asking, its domain, and what it will see, and chooses Allow or Don't allow. They get an email after each connection, and can disconnect agents at /doorman-ai/connections, linked from their profile and from WooCommerce's My Account menu.

Offered access:

* account:read: the account's name and email address.
* orders:read (with WooCommerce): the account's own orders, with tracking numbers from WooCommerce Shipment Tracking, Advanced Shipment Tracking, AfterShip, and YITH Order Tracking.

Turn sign-in off under Settings → Doorman.ai → Account sign-in. Agents already connected keep working until the customer disconnects them. Developers can change the scopes with the doorman_ai_scopes filter and the account information with doorman_ai_account_facts.

== Upgrading from Open Concierge ==

Doorman.ai is the new name of Open Concierge. WordPress sees it as a new plugin, so:

1. Install and activate Doorman.ai. It stays idle while Open Concierge is active.
2. Deactivate Open Concierge. Doorman.ai then copies its settings and takes over its conversation log.
3. Check Settings → Doorman.ai, then delete Open Concierge.

Personal agents find the new endpoint through /.well-known/poppy.json on their next visit. An OPEN_CONCIERGE_API_KEY constant in wp-config.php keeps working; DOORMAN_AI_API_KEY is the new name. Deepgram voice uses DOORMAN_AI_DEEPGRAM_API_KEY, which is separate from the chat key.

== Changelog ==

= 0.4.0 =
* Ready for the wordpress.org plugin directory. Sites that install it from wordpress.org get updates from there, through WordPress's own updater. The copy on GitHub Releases keeps its own update check.
* The settings page loads its script and styles as files (admin.js and admin.css) instead of printing them in the page, and the sign-in pages for AI agents load signin.css.
* Every form field and address parameter the plugin reads is unslashed and sanitized before use.
* Personal agents' ES256 and PS384 signatures are checked with PHP's OpenSSL extension. The bundled phpseclib library is gone, and the zip is smaller.
* The readme lists every outside service the plugin can contact, including the daily model list refresh, voice samples and Google Calendar booking, and has Installation and FAQ sections.

= 0.3.18 =
* Open Doorman Admin from WordPress over HTTPS. Sign in with GitHub to review your setup, try House rules and test a draft as a visitor or a personal agent. The connection is optional.
* Send a draft back for review. Only Save Changes in WordPress publishes it. Your existing settings stay in place.
* Check for changes to available chat models and upcoming voice model retirements.

= 0.3.17 =
* Open Settings → Doorman.ai → Integrations to check saved providers, WooCommerce permissions and booking options. Planned integrations and separate installs are labeled.
* Manage capabilities such as Google Calendar booking on the Integrations tab. Your saved settings stay in place.

= 0.3.16 =
* Open the Inbox under Settings → Doorman.ai to review saved chat forms and leads. Filter by email status, mark requests resolved and reopen them. Existing records start open. Status changes do not send email.
* Follow links between a request and its record in Data & privacy. Manage exports, deletion, the visitor notice and optional cleanup of resolved requests there. Cleanup is off by default.
* Review an updated visitor notice without reloading or losing an unsent question. Closing the widget cancels a pending call continuation.
* Restore WooCommerce add-to-cart buttons, the in-call layout and microphone mute controls. Keep the shared widget compatible with hosted Vapi calls. The WordPress provider choices stay the same.

= 0.3.15 =
* Chat provider can be Anthropic Claude (Claude Haiku 5.5 by default, also Sonnet 5.5 and Opus 5.5), through Anthropic's Messages API, or Meta Muse (muse-spark-1.3 by default) at Meta's Model API. Voice for both uses a separate provider with its own key.
* Changing the chat provider to a different address needs a new API key, or, with a key in wp-config.php, a confirmation, so a saved key never goes to another provider.
* Links in the site's menus that lead to other websites are offered in the chat as cards that open in a new tab. The site's own pages open in the same tab and the conversation carries on.
* Model and voice lists refresh from the providers once a day, and the settings can play a sample of each voice.
* An invite bubble can appear next to the chat button.
* Optional Mystery shopper with four profiles, a test exchange and suggested improvements. A free drmn.ai account is required only for this feature.
* Export or delete a team request locally without an account.
* Chat provider can be Google Gemini (gemini-3.8-flash by default, also gemini-3.5-flash-lite and gemini-4-argon), through Google's OpenAI-compatible address. OpenAI's default chat model is now gpt-6.2-sol, with gpt-6.3-astra, gpt-6-luna, gpt-5.5 and gpt-5.4-mini also listed. GPT-5, GPT-6 and Gemini 3 and later reason at low effort, like Grok.
* Voice provider can be OpenAI Realtime (gpt-realtime-2.1 by default, voice marin) or Google Gemini Live (gemini-3.8-live by default, voice Kore). Both hear and speak in one model. OpenAI connects over WebRTC; Gemini over its Live WebSocket with a single-use token. The API key never reaches the browser.
* OpenAI and Gemini voice use the chat key when chat is on the same provider. Otherwise they use a key of their own, saved under Voice Calls or set as DOORMAN_AI_OPENAI_API_KEY or DOORMAN_AI_GEMINI_API_KEY in wp-config.php.
* One conversation across typing and talking: a call starts knowing what the visitor typed, and what was said on the call joins the chat, so a question typed afterwards has the context. With OpenAI and Gemini, the chat shows what the visitor said as well as the assistant's answers.
* During a call, every provider can use the site's own tools (such as order lookup), not only site search, lead capture, show on page and end call.

= 0.3.14 =
* New capability "Book appointments in the chat (Google Calendar)", under Requests & Agents. Connect your Google Calendar once, set your booking hours, and the assistant offers two or three open times, agrees one with the visitor (or their personal agent), and books it. The visitor gets Google's invitation by email. Only free times inside your hours are offered, the time is checked again just before booking, and each visitor can book at most two times a day.
* When booking in the chat is on, the "Pick a time" button and the request form stay as fallbacks if a time can't be booked.
* Voice calls point visitors to the text chat to book.
* Bookings are made one at a time, so two visitors can't take the same time. A Google outage no longer pauses booking; only a connection Google has turned down does.

= 0.3.13 =
* New "Booking calendar" setting under Requests & Agents. Paste the address of your booking page, such as a Google Calendar appointment schedule, Calendly, or Cal.com. When a visitor wants to book, the chat shows a "Pick a time" button that opens it, and they choose an open time there. You can change the button's words. Personal agents get the address in text, and voice mentions the calendar.
* Take requests now uses a short form in the chat instead of asking for each detail one message at a time. The assistant fills in what the visitor already said, and the visitor checks it and taps Send request. Nothing is sent until they do.

= 0.3.12 =
* New "About your business" field under Settings → Doorman.ai → Assistant & Widget. Write your services, prices, where you work, whether you see people in person or online, how to book, and answers to common questions. The assistant reads it first and prefers it over the site's pages.
* The assistant skips theme demo pages full of placeholder text (lorem ipsum) and empty pages, so it no longer answers from them or links to them. A real page that still holds one demo section keeps its real text and drops the placeholder sentences.
* New "Pages the assistant reads" setting: every published page, or only the pages in your menus. The home page, the blog page, posts and products are always read.
* New "Pages to skip" list, one page id, address or path per line.

= 0.3.11 =
* Lead capture accepts a Contact Form 7 hash id, such as 4a448d5, as well as an older numeric id. Contact Form 7 5.8 and later use these hashes in their shortcodes. Forwarding passes the id through unchanged, so a hash that starts with 0 keeps its leading zero, and a hash that isn't found is not looked up as another post.
* During a voice call, the message box sits on its own row above End call, Mute and Send, so its placeholder is no longer cut off.

= 0.3.10 =
* WordPress checks GitHub Releases for a newer doorman-ai.zip. A new version shows on Plugins and on Dashboard → Updates, and updates with one click. A copy from before this version cannot run that check: upload this zip once, and later releases update on their own.
* View version details shows the notes for that release.
* Enable auto-updates uses WordPress's own updater. The check also runs during WP-Cron, so an automatic update can install when nobody is in the dashboard.

= 0.3.9 =
* Settings → Doorman.ai is now four tabs in one form: Assistant & Widget, Chat & Voice, Requests & Agents, and Alerts & Limits. Switching tabs and saving keeps every field. The open tab stays in the page address. Without JavaScript, every section stays visible and still saves.
* Chat provider is xAI (Grok), OpenAI, or a custom OpenAI-compatible address. Choosing xAI or OpenAI fills in that provider's address and default model (grok-4.7 at https://api.x.ai/v1, gpt-5.5 at https://api.openai.com/v1), including when JavaScript is off. Custom keeps an address and model you type.
* Model and voice fields are dropdowns of documented choices, each with Custom… for a value that is not in the list. A saved id that is not listed is kept. xAI voice offers eve, ara, rex, sal, and leo. Deepgram lists its speech models, think models, Aura and Flux voices, and region.
* The install zip leaves out Composer and PHPUnit files, vendor/, and the PHPUnit cache.

= 0.3.8 =
* Voice can use Deepgram's Voice Agent API as well as xAI. Choose it under Settings → Doorman.ai → Voice provider. xAI stays the default, so existing voice setups keep working.
* A Deepgram API key can be saved on the settings page, where it is masked after saving, or defined as DOORMAN_AI_DEEPGRAM_API_KEY in wp-config.php. The browser only receives a short-lived token.
* Deepgram settings cover the speech model (default nova-3), the think provider and model, the Aura voice (default aura-2-thalia-en), the voice region, and an optional custom OpenAI-compatible model address. Those fields stay hidden while xAI is selected.
* The Status checklist mints a Deepgram token when Deepgram is the voice provider, so a bad key shows up there.

= 0.3.7 =
* Cheaper replies with the AI provider's prompt cache. The instructions and site information now come first and stay the same on every request, so xAI (and OpenAI) bill them at the lower cached rate after the first message. The pages found for each question go just before the latest message instead of inside the instructions.
* On xAI, each chat and each personal agent conversation now sends its own conversation id (x-grok-conv-id), so all of its requests reach the same cache. Website chats use a random id from the widget, hashed before it leaves your site.
* Long chats are cut from the start in steps of 6 messages (website, up to 16) or 10 (personal agents, up to 30) instead of one at a time, so the start of each request stays the same for several turns.
* Settings: a new Prompt cache row in Status shows the last 7 days of requests, prompt tokens, how many came from the cache, and reply tokens.

= 0.3.6 =
* New: alerts when the AI provider stops answering. When chat, voice, or agent replies fail because the account is out of credit, the key is refused, or the model is unknown, the site's admins get an email right away. Rate limits, provider errors, and timeouts count after 3 failures in a row. At most one email per problem every 6 hours, and one more when the assistant answers again.
* While it lasts, a notice shows on every wp-admin screen for administrators, with what went wrong, what to do, and a Check again button. Each person can dismiss it until the next problem.
* Settings: new Alerts section (on by default; send to the admin email or another address, optionally to every administrator). The last 30 alerts are listed at the bottom of the settings page, with whether the email went out, in case the site can't send email.
* While it's down, the plugin asks the provider again every hour, so a fix is noticed without visitor traffic.
* Visitors and personal agents now get a clear message that the assistant is unavailable, instead of a generic error, and the widget leaves that message out of the conversation it sends back.
* The settings page's AI provider check now says what to do for each kind of failure.

= 0.3.5 =
* Links in the assistant's chat replies are now clickable and open in a new tab.
* New: Requests from visitors (off by default). In the chat, the assistant can take a request such as booking a consultation: it asks for a name, an email or phone, and what you set under "What to ask for", reads the details back, and only after the visitor confirms, emails them to you. It never books or promises anything. Requests are also listed on the settings page, with whether the email went out, and are kept on your site (the last 50) until you delete the plugin.
* At most 3 requests per visitor and 30 per site each day.

= 0.3.4 =
* New setting: Widget position, under Settings → Doorman.ai → On your website. Bottom right is the default. Bottom left, bottom center, middle right, and middle left move the button clear of another chat bubble, such as WhatsApp or live chat. On a narrow screen the middle positions drop to the bottom of that side.
* Developers can override the position on one page with the doorman_ai_widget_position filter. An empty or unknown value is treated as bottom right.
* The voice site-search endpoint now accepts requests only from this site's own pages, the same way chat and voice session requests do.
* A chat link can ask a question for the visitor: end it with #doorman-chat= and the question, or add a data-doorman-ask attribute. The chat opens and sends it.
* New setting, Chat links (on by default): a plain #doorman-chat link sends its own text, such as "Book a style consultation", as the first question. Each question is one chat reply on your AI account.
* The same question isn't sent twice on one page view, and a question in the page address isn't sent again on reload.

= 0.3.3 =
* The plugin's name is now written Doorman.ai, in the plugins list, under Settings, and in its notices. Nothing else changes: same folder, settings, tables, and endpoints, so it updates in place.

= 0.3.2 =
* Any link to #doorman-chat, or any element with the class doorman-ai-open, now opens the chat. Use it to make a page button start a conversation. A link from another page, such as /#doorman-chat, opens the chat when that page loads.

= 0.3.1 =
* New setting: Longest reply (tokens), 1,500 by default. It caps what one chat or agent reply can cost. With xAI, Grok also reasons at low effort, since reasoning is billed too. A provider that refuses these fields is asked again without them.
* The protocol validator's test messages get a fixed answer, with no AI call, so running the validator no longer spends AI credit or the daily reply allowance.

= 0.3.0 =
* AI agents can sign in to a customer's account, with the customer's consent, by Direct Sign-In or Device Sign-In (Personal Agent Protocol 1.0, section 4). The site publishes OAuth metadata at /.well-known/oauth-protected-resource and /.well-known/oauth-authorization-server.
* With WooCommerce, a signed-in agent can ask about the customer's own orders: status, items, totals, shipping, and tracking. Read-only. Tracking numbers from WooCommerce Shipment Tracking, Advanced Shipment Tracking, AfterShip, and YITH Order Tracking are included, and an order older than the 50 most recent is found when the customer gives its number.
* When a question needs the account, the assistant asks the agent to sign in (an authorization event), and a conversation that used an account stays with that account.
* Customers see and disconnect their connected agents at /doorman-ai/connections, and get an email for each new connection.
* New setting: Account sign-in (on by default).

= 0.2.2 =
* Table repair no longer depends on the MySQL GET_LOCK function, which some shared hosts block. A row in the options table now guards it.
* When the database refuses to create a table, the settings page shows what the database said, and explains a missing CREATE right (for example an OVH Web Cloud DB user set to Read / Write instead of Admin).

= 0.2.1 =
* Fixed: switching from Open Concierge could lose database tables when several page loads arrived at the same moment, after which every personal agent was refused with "This Session JWT was already used." The move now runs in one page load at a time.
* Doorman.ai now checks its tables on update and repairs them: it creates missing ones, adopts an Open Concierge table left behind, and sets a table in an old layout aside under a new name, so its data is kept, before starting a fresh one.
* A database that refuses a write now gets a server_error answer, a line in the PHP error log, and an immediate repair, rather than being reported to the agent as a replayed Session JWT.
* Settings → Doorman.ai shows a Database row with the state of the tables and any recent repair.

= 0.2.0 =
* Renamed from Open Concierge to Doorman.ai, with a one-time move of the old settings and data.
* /.well-known/poppy.json is served only on the site's own host, so organization.domain always matches the host that served it. Requests on any other host, such as the bare domain of a www site, redirect there.

= 0.1.0 =
* First version.

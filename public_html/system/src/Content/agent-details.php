<?php
/*
 * Extra detail for each agent's page: feature cards, quick facts, a sample of the agent
 * at work and common questions. Agents built in the admin panel use what you type there instead.
 * features: [title, description]   stats: [value, label]   sample: [who, text]   faqs: [question, answer]
 */
return [
    'mark' => [
        'features' => [
            ['A week of posts in a minute', 'LinkedIn, Facebook, Instagram and X posts written for each platform, in your voice, around UK dates your audience cares about.'],
            ['Branded picture on every post', 'A clean picture in your brand colour with a short headline and your name. Made automatically, ready for Instagram.'],
            ['Posts go out by themselves', 'Connect your pages once with the platform\'s own sign-in. Approved posts publish at the time you choose, with a link to the live post.'],
            ['Daily posting on autopilot', 'Choose 7 posts a week for one a day. Every Monday Mark writes the next week and emails you to approve, or schedules them straight away.'],
            ['Talk to Mark like a colleague', 'Type "never mention prices" or "more posts about payroll". He changes his settings, shows what changed, and you can undo it.'],
            ['You stay in control', 'Edit any post, ask for a rewrite, change the picture text or reject it. Nothing goes out until it is approved.'],
        ],
        'stats' => [['7', 'posts a week, one a day'], ['1 min', 'to write a whole week'], ['4', 'platforms in one place']],
        'sample' => [
            ['Mark', 'Scheduled for Tuesday 8:30am'],
            ['post', "January is closer than it looks. Three things to gather now for your self assessment: bank statements, P60 or invoices, and receipts for business costs. Start a folder today and thank yourself later.\n\n#SelfAssessment #SmallBusiness"],
            ['image', 'Three tax checks before 31 January'],
        ],
        'faqs' => [
            ['Do I give you my social media passwords?', 'No. You press Connect and sign in on Facebook, LinkedIn or X\'s own page. We never see your password, and you can disconnect at any time.'],
            ['Will posts sound like AI?', 'Mark writes in the voice you describe and avoids repeating topics. You can tell him what to say more of, or never say, at any time.'],
            ['Can I post by hand instead?', 'Yes. Copy any post with one click, or export the whole calendar.'],
        ],
    ],
    'ray' => [
        'features' => [
            ['Every email sorted', 'Each new email is sorted into enquiries, clients, invoices, suppliers, newsletters or spam, with urgent ones flagged at the top.'],
            ['Replies drafted in your tone', 'Ray writes a reply for every email that needs one, using what you have told him about your business, prices and booking link.'],
            ['Your own labels', 'Ask for labels such as Government, Clients or VIP. In Gmail they appear as real labels; in other mail, as folders if you want.'],
            ['Chasers that stop on reply', 'Tell Ray who you are waiting on and for what. He sends polite reminders, a little firmer each time, and stops when they answer.'],
            ['Morning summary', 'A short email each morning: what came in, what is urgent and what is waiting for your reply.'],
            ['Talk to Ray', 'Type instructions such as "treat anything from HMRC as urgent". He updates himself, shows exactly what changed, and you can undo it.'],
        ],
        'stats' => [['10 min', 'between inbox checks'], ['60 days', 'then email text is deleted'], ['0', 'emails deleted or moved']],
        'sample' => [
            ['email', 'Mark Evans: HMRC letter, deadline Friday'],
            ['label', 'Urgent · Client · Government'],
            ['Ray', "Hi James,\n\nThanks for sending this. We can deal with the HMRC letter before Friday. Could you send a photo of both pages today? I'll call you tomorrow morning to go through it.\n\nKind regards,\nSarah"],
        ],
        'faqs' => [
            ['Does Ray send emails without asking?', 'Only if you switch that on, and then only for new enquiries. Everything else waits for you to press Send.'],
            ['Which email works?', 'Gmail, Google Workspace, 20i, Zoho, Fastmail, iCloud and most business email. You enter your address and password; we find the settings. Microsoft 365 is coming soon.'],
            ['Is my email safe?', 'Your password is stored encrypted, Ray never deletes or moves your email, and email text is removed from our system after 60 days.'],
        ],
    ],
    'scout' => [
        'features' => [
            ['New businesses every morning', 'Newly registered UK limited companies and LLPs in your towns and industries, collected from Companies House each weekday.'],
            ['Researched for you', 'Scout searches the web for each company: its website, a business email and phone number, its LinkedIn page, what it does and what it is likely to need.'],
            ['Scored and explained', 'Each business gets a score from 1 to 10 against what you sell, with a one-line reason.'],
            ['Daily email', 'The best new leads arrive in your inbox every weekday morning. Download them all as a spreadsheet whenever you like.'],
            ['Works with BritishCRM', 'Connect BritishCRM and leads go straight into your pipeline. AI then writes a personal first email with your prices for each one, ready for you to approve.'],
            ['UK rules built in', 'Only limited companies and LLPs are included, which you can email at their business address under PECR, as long as you offer an opt-out.'],
        ],
        'stats' => [['Daily', 'researched leads'], ['1-10', 'score with reasons'], ['1 click', 'to connect BritishCRM']],
        'sample' => [
            ['prospect', 'Harbour Lane Coffee Ltd · Leeds · registered 3 days ago'],
            ['score', '8'],
            ['Scout', 'New independent coffee shop with two directors. Website lists hello@harbourlane.co.uk. Likely to need VAT registration and payroll for their first staff.'],
        ],
        'faqs' => [
            ['Does Scout email people by himself?', 'No. Scout finds and researches leads and sends them to you. To email them, connect BritishCRM: it writes each first email with AI and you approve it before it goes.'],
            ['What is BritishCRM?', 'Our CRM for UK businesses. Connected to Scout, every lead lands in your pipeline with the research attached, and first emails, replies and follow-ups are tracked in one place. It has a free trial.'],
            ['Where do the leads come from?', 'Companies House, the official register of UK companies, plus Scout\'s own web research on each company. Nothing is bought from data brokers.'],
            ['Is cold email allowed in the UK?', 'You can email limited companies and LLPs at their business address if every message offers an easy opt-out. Sole traders and partnerships need consent first, so Scout leaves them out.'],
        ],
    ],
    'grace' => [
        'features' => [
            ['Answers when you cannot', 'After hours, at lunch and when every line is busy, callers reach a friendly British voice instead of voicemail.'],
            ['Honest from the first word', 'Grace says she is a virtual assistant for your business, so callers always know who they are talking to.'],
            ['Clear call summaries', 'You get a short summary of every call by email: who called, why, and what they need next.'],
            ['Only approved answers', 'She answers from the facts you give her and never guesses prices, deadlines or advice.'],
            ['Puts urgent calls through', 'Urgent or sensitive calls, or callers who ask for a person, are put through to your team straight away.'],
            ['Try her before going live', 'Type to Grace in your dashboard to check her answers before she takes real calls.'],
        ],
        'stats' => [['24/7', 'calls answered'], ['Every', 'call summarised for you'], ['Minutes', 'to set up']],
        'sample' => [['caller', 'Hi, can I book a meeting about my tax return next week?'], ['Grace', 'Of course. I\'ll text you a link to our diary now so you can pick a time that suits you. Can I take your name?']],
        'faqs' => [['Do I need a new phone number?', 'No. We give you a local number, and you can forward your existing number to it when you are busy or closed.'], ['Will callers know it is AI?', 'Yes. Grace introduces herself as a virtual assistant, which is the honest and legal way to do it.'], ['What does it cost to run?', 'Your plan includes a set number of call minutes each month. You can see the minutes used in your dashboard.']],
    ],
    'brian' => [
        'features' => [
            ['Instant replies', 'Answers common questions on WhatsApp in seconds, day or night.'],
            ['Collects documents', 'Asks for what you need and keeps the photos and files people send with the conversation.'],
            ['Your rules', 'List the topics Brian must never answer alone. Those go straight to your team.'],
            ['Captures new enquiries', 'Every new enquiry is logged with the full conversation, and you get an email alert.'],
            ['Hands over smoothly', 'Your team replies from the dashboard. Brian stays quiet until the conversation is resolved.'],
            ['Try him first', 'Type to Brian in your dashboard to check his replies before customers see them.'],
        ],
        'stats' => [['Seconds', 'to answer'], ['24/7', 'on WhatsApp'], ['Every', 'conversation kept']],
        'sample' => [['client', 'Hi, what do you still need from me for my return?'], ['Brian', 'Hi Priya, we still need your April to June bank statements. You can send a photo or PDF here and I\'ll pass them to the team.']],
        'faqs' => [['Which WhatsApp number is used?', 'A WhatsApp Business number for your company. We set it up with you through Twilio or Meta.'], ['Can Brian message people first?', 'WhatsApp only allows replies within 24 hours of a customer\'s last message, unless they agreed to an approved template. Brian replies to people who message you.']],
    ],
    'max' => [
        'features' => [
            ['Works through your list', 'Upload a spreadsheet of names and numbers and say what the calls are for. Max calls in the hours you choose.'],
            ['Honest and polite', 'He says who he is calling for and that he is a virtual assistant, and ends the call politely if it is a bad time.'],
            ['Respects "no"', 'Anyone who asks not to be called again is added to your do-not-call list straight away.'],
            ['An outcome for every call', 'Interested, call back, not interested, no answer or voicemail, with a short summary.'],
            ['Overflow cover', 'When your team is busy, Max answers your line and takes the details.'],
            ['Results to download', 'Export every call\'s outcome and summary as a spreadsheet.'],
        ],
        'stats' => [['Hundreds', 'of calls a day'], ['Every', 'call summarised'], ['You', 'set the hours']],
        'sample' => [['Max', 'Hello, this is Max, a virtual assistant calling for Smith Accountants about the quote you asked for last week. Is now a good time?'], ['customer', 'Yes, go on.']],
        'faqs' => [['Who can Max call?', 'People who have asked to hear from you or are your existing customers, such as enquiries, quotes, renewals and appointments. UK rules (PECR) do not allow automated marketing calls to people who have not agreed, so Max is not for cold calling.'], ['What about the TPS?', 'Max is for people you already have a relationship with. Check numbers against the Telephone Preference Service before any sales call, and never upload bought lists.']],
    ],
    'luca' => [
        'features' => [
            ['Bank statements to books', 'Upload statements as PDF or CSV. Luca categorises every line using your rules and flags anything unusual.'],
            ['Client email desk', 'Luca drafts replies in your connected mailbox and leaves you a private note on what to check before sending.'],
            ['Works in your portals', 'He signs in to Xero, QuickBooks and other portals with saved, encrypted logins, and you can take control at any time.'],
            ['Asks before anything final', 'Submitting, paying and sending always wait for your approval. HMRC filing is never automated.'],
            ['Runs on a schedule', 'Set jobs to run daily or weekly, so the routine work is done before you start.'],
            ['A report for every job', 'Every step, file and decision in one report you can download and keep.'],
        ],
        'stats' => [['24/7', 'scheduled jobs'], ['Every', 'final step approved by you'], ['UK', 'GDPR and data in the UK and EU']],
        'sample' => [['you', 'Categorise the March statement for Harbour Lane Coffee and draft the VAT summary.'], ['Luca', 'Done: 212 transactions categorised, 4 flagged for you. The VAT summary is in the report. Shall I save it as a draft in Xero?']],
        'faqs' => [['Where do I sign up?', 'Luca has his own workspace at luca.britishaiagents.com, with a free trial.'], ['Is my clients\' data safe?', 'Sign-ins are encrypted, every action is logged, and anything final waits for your approval. See the Trust centre on the Luca site.']],
    ],
];

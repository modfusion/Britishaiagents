<?php
$who = setting('legal_name') ?: setting('company_name', 'British AI Agents');
$email = setting('contact_email');
$mail = '<a href="mailto:' . e($email) . '">' . e($email) . '</a>';
?>
<section class="page-head"><div class="wrap"><h1>Privacy notice</h1><p class="muted">Last updated <?= e(date('j F Y', filemtime(__FILE__))) ?></p></div></section>
<section class="section-tight">
  <div class="wrap prose">
    <p>This notice explains how <?= e($who) ?><?= setting('company_number') ? ' (company number ' . e(setting('company_number')) . ')' : '' ?> ("we", "us") collects and uses personal data when you visit this website, use our AI agents, or deal with a business that uses them. Contact us about privacy at <?= $mail ?><?= setting('registered_address') ? ' or write to ' . e(setting('registered_address')) : '' ?>.</p>

    <h2>Contents</h2>
    <ul>
      <li><a href="#who">Who this notice covers, and our role</a></li>
      <li><a href="#collect">What we collect</a></li>
      <li><a href="#use">How we use it and our lawful basis</a></li>
      <li><a href="#ai">How our AI agents use data</a></li>
      <li><a href="#connected">Connected accounts: Google, Microsoft and social media</a></li>
      <li><a href="#share">Who we share it with</a></li>
      <li><a href="#transfers">International transfers</a></li>
      <li><a href="#keep">How long we keep it</a></li>
      <li><a href="#security">Security</a></li>
      <li><a href="#rights">Your rights</a></li>
      <li><a href="#other">Children, changes and cookies</a></li>
    </ul>

    <h2 id="who">Who this notice covers, and our role</h2>
    <ul>
      <li><strong>Website visitors and enquirers.</strong> We are the controller of your data.</li>
      <li><strong>Our customers and their team members</strong> who have an account with us. We are the controller of your account, billing and usage data.</li>
      <li><strong>People our agents deal with for our customers</strong>, such as someone who emails, calls or messages a business that uses our agents, someone on a call list, or a business found by our lead research agent. Here the business using our agents is the controller and decides why the data is used; we are its processor and act only on its instructions. Please contact that business first about your data. We will help it, and you can always contact us.</li>
    </ul>

    <h2 id="collect">What we collect</h2>
    <ul>
      <li><strong>Enquiries:</strong> details you give in our forms (name, work email, phone, company, website, industry, team size, the agents you are interested in, your message and preferred call time), figures you send from the ROI calculator, and where you arrived from (such as a campaign link).</li>
      <li><strong>Accounts and billing:</strong> your name, email, company, password (stored only as a secure hash), sign-in times, your subscriptions, and payment records. Card details are taken and held by Stripe; we never see or store full card numbers.</li>
      <li><strong>What you give the agents:</strong> brand details, logos, instructions, knowledge, posts and approvals, call lists, opening hours, answers to common questions and similar settings.</li>
      <li><strong>Email (Ray):</strong> if you connect a mailbox, the emails it receives (sender, subject, text), the summaries and draft replies the agent writes, labels, reminders you set up and the replies you send.</li>
      <li><strong>Calls and WhatsApp (Grace, Max and Brian):</strong> phone numbers, what is said on calls (as text), call outcomes and summaries, WhatsApp messages and any files sent, and call recordings if the business switches recording on. Callers are told when a call may be recorded.</li>
      <li><strong>Lead research (Scout):</strong> public company information from Companies House (including company directors' names) and business contact details published on a company's own website or public listings, such as a general email address, phone number and social media pages. Scout looks for business contact details, not personal ones.</li>
      <li><strong>Connected accounts:</strong> the access permissions and basic account details described <a href="#connected">below</a>.</li>
      <li><strong>Usage and technical data:</strong> AI usage and credits per agent, error logs, your IP address and browser type when you use our forms or sign in, used for security and to prevent abuse.</li>
    </ul>

    <h2 id="use">How we use it and our lawful basis</h2>
    <ul>
      <li>To respond to enquiries and arrange reviews. Lawful basis: steps at your request before a contract, and our legitimate interest in answering business enquiries.</li>
      <li>To provide your account and the agents you subscribe to, take payment, and send service emails (such as receipts, summaries, credit alerts and security messages). Lawful basis: performance of our contract with you, and our legal obligations for financial records.</li>
      <li>To process data for the businesses that use our agents (emails, calls, messages, call lists and leads), on their instructions. Lawful basis: the business relies on its own lawful basis; we act as its processor under our terms.</li>
      <li>To find and research possible business customers for our customers, and for our own marketing. Lawful basis: legitimate interests in business-to-business marketing. We use business contact details only, and anyone can object at any time; we then stop and add them to a do-not-contact list.</li>
      <li>To keep the service secure, measure AI costs, and improve reliability. Lawful basis: legitimate interests.</li>
      <li>To send occasional tips about AI agents, only if you ticked the box to receive them. Lawful basis: consent. You can unsubscribe at any time.</li>
    </ul>

    <h2 id="ai">How our AI agents use data</h2>
    <p>Our agents send the text they need (for example an email to sort, or what a caller just said) to an AI model provider to write a reply, summary or post. We use paid business API accounts, under which providers do not use the content to train their models. We do not use your data, or the data our agents handle for you, to train AI models.</p>
    <p>Agents do not make decisions with legal or similarly significant effects about anyone. Posts and email replies are drafts until a person approves them, unless the business has chosen to let an agent send or post automatically. AI can make mistakes, so businesses are asked to check important answers.</p>

    <h2 id="connected">Connected accounts: Google, Microsoft and social media</h2>
    <p>When you connect an account, you sign in on that company's own page and we never see your password. We store the access permission it gives us, encrypted, and use it only for the feature you connected it for. You can disconnect at any time in your settings, or remove our access in the other company's settings; we delete the stored permission when you disconnect or close your account.</p>
    <ul>
      <li><strong>Google (Gmail and Google Workspace)</strong> and <strong>Microsoft (Outlook, Hotmail and Microsoft 365)</strong>: we read new emails in the connected mailbox so Ray can sort them and draft replies, and we send or save the replies you approve. Our use of information received from Google APIs adheres to the <a href="https://developers.google.com/terms/api-services-user-data-policy" rel="noopener" target="_blank">Google API Services User Data Policy</a>, including the Limited Use requirements. We do not use Google or Microsoft user data for advertising, do not sell it, do not use it to train AI models, and do not let people read it unless you ask us to help, it is needed for security, or the law requires it.</li>
      <li><strong>Facebook and Instagram (Meta), LinkedIn and X</strong>: we store your account or page name and ID and the permission to publish, and use them only to publish the posts you approve and show you where they went.</li>
      <li><strong>TikTok</strong>: we use your basic profile (display name and account ID) and permission to upload posts to your TikTok drafts or publish them, together with the privacy setting you choose for your posts. We use this only to deliver the posts you approve.</li>
      <li><strong>WhatsApp</strong>: messages are sent and received through Twilio or Meta's WhatsApp Business service on the business's number.</li>
    </ul>

    <h2 id="share">Who we share it with</h2>
    <p>We use carefully chosen service providers, who process data only on our instructions and under contract:</p>
    <ul>
      <li>Hosting and email: our web hosting provider and our email delivery provider.</li>
      <li>Payments: Stripe.</li>
      <li>AI models: the provider we have chosen for each task, currently from Anthropic, Google (Gemini) or OpenAI.</li>
      <li>Calls, text messages and WhatsApp: Twilio, and Meta for WhatsApp.</li>
      <li>The platforms you connect: Google, Microsoft, Meta, LinkedIn, X and TikTok, which receive what you choose to send or publish.</li>
      <li>BritishCRM or another CRM, if a customer connects one to receive their leads.</li>
    </ul>
    <p>We also receive public data from Companies House. We may share data where the law requires it, to protect our rights or others' safety, or with a buyer if our business is sold (who must keep to this notice). We do not sell personal data.</p>

    <h2 id="transfers">International transfers</h2>
    <p>Some providers, such as AI, payment and messaging providers, process data outside the UK, often in the USA. When they do, we rely on UK adequacy regulations (including the UK-US data bridge where the provider is certified) or the International Data Transfer Agreement or UK Addendum to the EU standard contractual clauses.</p>

    <h2 id="keep">How long we keep it</h2>
    <ul>
      <li>Enquiries that do not become customers: up to 24 months after our last contact.</li>
      <li>Email text and draft replies handled by Ray: deleted automatically after 60 days. The sorting record (sender, subject, category and summary) stays while the mailbox is connected.</li>
      <li>Call and chat transcripts, recordings, call lists, posts and leads: while the customer's account is open, unless they delete them sooner. Numbers on a do-not-call list are kept so we never call them again.</li>
      <li>Account data: while the account is open, and deleted within 90 days after it closes, except billing and tax records, which we keep for 6 years as the law requires.</li>
      <li>Connection permissions: until you disconnect or close your account.</li>
    </ul>

    <h2 id="security">Security</h2>
    <p>We use encrypted connections (HTTPS), encrypt stored passwords to other services and access permissions, hash account passwords, limit staff access, and log access to customer accounts by our team (for example when we help set up an agent). No system is perfectly secure, so please use a strong, unique password and tell us straight away if you think your account is at risk.</p>

    <h2 id="rights">Your rights</h2>
    <p>You have the right to access your personal data, to have it corrected or deleted, to restrict or object to how we use it (including the absolute right to object to direct marketing), to data portability, and to withdraw consent at any time. To use any of these rights, email <?= $mail ?>. If our agents handled your data for a business, we will pass your request to that business and help it respond.</p>
    <p>If you are unhappy with how we have handled your data, you can complain to the Information Commissioner's Office at ico.org.uk or on 0303 123 1113. We would appreciate the chance to put things right first.</p>

    <h2 id="other">Children, changes and cookies</h2>
    <p>Our services are for businesses and are not aimed at children under 18.</p>
    <p>We will update this notice when our services change, and tell customers by email about important changes.</p>
    <p>We use one essential cookie to keep forms and sign-in secure, and your browser remembers your light or dark display choice. See our <a href="/cookies">cookies page</a>.</p>
  </div>
</section>

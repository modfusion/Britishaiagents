<?php
$who = setting('legal_name') ?: setting('company_name', 'British AI Agents');
$email = setting('contact_email');
$mail = '<a href="mailto:' . e($email) . '">' . e($email) . '</a>';
?>
<section class="page-head"><div class="wrap"><h1>Terms of service</h1><p class="muted">Last updated <?= e(date('j F Y', filemtime(__FILE__))) ?></p></div></section>
<section class="section-tight">
  <div class="wrap prose">
    <p>These terms apply to this website and to our AI agents and customer accounts (together, the "service"). The service is provided by <?= e($who) ?><?= setting('company_number') ? ', a company registered in England and Wales with number ' . e(setting('company_number')) : '' ?><?= setting('registered_address') ? ', of ' . e(setting('registered_address')) : '' ?> ("we", "us"). By using the website you accept the website parts of these terms; by creating an account or subscribing you accept all of them on behalf of your business ("you").</p>
    <p>The service is for businesses. If you are a consumer, please contact us before subscribing.</p>

    <h2>Contents</h2>
    <ul>
      <li><a href="#site">1. Using this website</a></li>
      <li><a href="#account">2. Your account</a></li>
      <li><a href="#plans">3. Plans, trials and payment</a></li>
      <li><a href="#credits">4. AI credits and allowances</a></li>
      <li><a href="#pause">5. Stopping and pausing agents</a></li>
      <li><a href="#yours">6. Your responsibilities</a></li>
      <li><a href="#ai">7. AI output</a></li>
      <li><a href="#platforms">8. Connected platforms</a></li>
      <li><a href="#acceptable">9. Acceptable use</a></li>
      <li><a href="#data">10. Data protection</a></li>
      <li><a href="#ip">11. Intellectual property</a></li>
      <li><a href="#service">12. Availability and changes</a></li>
      <li><a href="#liability">13. Liability</a></li>
      <li><a href="#end">14. Ending the service</a></li>
      <li><a href="#general">15. General</a></li>
    </ul>

    <h2 id="site">1. Using this website</h2>
    <p>The content on this website is general information about our services. It is not professional, legal, tax or financial advice. Examples, prices and estimates, including results from the ROI calculator, are illustrations and not quotes. You must not misuse the website, try to gain unauthorised access to it, or submit false or harmful information through our forms.</p>

    <h2 id="account">2. Your account</h2>
    <ul>
      <li>You must give accurate details and keep them up to date. The person who creates the account confirms they may agree to these terms for the business.</li>
      <li>Keep your password safe. You are responsible for what happens in your account, including actions by anyone you let use it.</li>
      <li>With your permission, our team may sign in to your account to set agents up or help you. We log when we do this.</li>
    </ul>

    <h2 id="plans">3. Plans, trials and payment</h2>
    <ul>
      <li>Each agent is sold on a plan with the features and monthly allowances shown when you subscribe. Prices exclude VAT unless stated.</li>
      <li>Payments are taken by Stripe. Subscriptions renew automatically each month or year until cancelled.</li>
      <li>Where a plan has a free trial, you are not charged until the trial ends. Cancel before then and you pay nothing.</li>
      <li>You can upgrade, downgrade or cancel at any time from Billing. Cancelling stops renewal at the end of the period you have paid for; we do not refund part periods unless the law requires it.</li>
      <li>If a payment fails we will tell you and Stripe will retry. If it is still unpaid, we may pause your agents until it is paid.</li>
      <li>We may change prices with at least 30 days' notice. The new price applies from your next renewal after the notice, and you can cancel before then.</li>
      <li>Free access we give (for example a trial or demo) can be ended by us at any time.</li>
    </ul>

    <h2 id="credits">4. AI credits and allowances</h2>
    <ul>
      <li>Each agent has a monthly allowance of AI credits, set by your plan or agreed with us, as well as allowances such as posts, emails, call minutes or leads. Your dashboard shows what you have used.</li>
      <li>Credits measure the AI work an agent does. When an agent's credits or allowances for the month are used up, it pauses until they reset on the 1st of the next month, or until you upgrade or we add more. We email you at 80% and 100%.</li>
      <li>Unused credits and allowances do not carry over to the next month and have no cash value.</li>
    </ul>

    <h2 id="pause">5. Stopping and pausing agents</h2>
    <ul>
      <li>You can stop any of your agents at any time from your dashboard and start it again later. A stopped agent does no work: it does not read or send emails, write or publish posts, make or answer calls, reply to messages or research leads. Your settings and work are kept.</li>
      <li>We may pause an agent for your account if payment is overdue, credits are used up, we reasonably believe it is being used against these terms or the law, a connected platform requires it, or to protect the service or other people. Where we can, we will tell you why first. While we have paused an agent you cannot restart it; contact us and we will help put it right.</li>
    </ul>

    <h2 id="yours">6. Your responsibilities</h2>
    <p>Our agents act for your business, so you remain responsible for what is sent, posted or said in your name. In particular you must:</p>
    <ul>
      <li>check posts, replies and other content before you approve them, or accept responsibility for anything you let an agent send or publish automatically;</li>
      <li>give the agents accurate information about your business, prices, opening hours and policies;</li>
      <li>have the right to use the mailboxes, phone numbers, social media accounts, contact lists, logos and content you connect or upload;</li>
      <li>follow the law that applies to your marketing and communications, including UK data protection law and the Privacy and Electronic Communications Regulations. For example: only call people you may lawfully call, screen call lists against the Telephone Preference Service where required, honour opt-outs (our do-not-call list helps), only message people on WhatsApp who have agreed to hear from you, and tell people when calls are recorded;</li>
      <li>not rely on agents for legal, tax, medical, financial or other regulated advice to your own customers.</li>
    </ul>

    <h2 id="ai">7. AI output</h2>
    <p>Our agents use AI models to write and summarise. AI can make mistakes, misunderstand or produce content that is out of date, so output may not always be accurate or suitable. We design the agents to work from the information you give them, to hand over to a person when unsure, and to leave posts and replies as drafts for your approval by default, but we cannot guarantee any particular result, number of leads or level of engagement.</p>

    <h2 id="platforms">8. Connected platforms</h2>
    <p>The service works with other companies' platforms, including Google, Microsoft, Meta (Facebook, Instagram and WhatsApp), LinkedIn, X, TikTok, Twilio, Stripe and Companies House. When you connect or use them you must also follow their terms and policies, such as TikTok's Terms of Service and Music Usage Confirmation when posting to TikTok. These platforms set their own limits and may change or withdraw features, ask you to reconnect, or limit posting. We are not responsible for their services, and we may change or remove a connection if a platform changes or requires it.</p>

    <h2 id="acceptable">9. Acceptable use</h2>
    <p>You must not use the service to:</p>
    <ul>
      <li>send spam or unlawful marketing, or contact people who have asked not to be contacted;</li>
      <li>publish or send anything unlawful, misleading, defamatory, hateful, harassing or infringing others' rights;</li>
      <li>impersonate anyone, or hide that a caller or messenger is a virtual assistant when asked;</li>
      <li>collect or misuse personal data unlawfully;</li>
      <li>try to break, overload, copy or reverse engineer the service, or get around credits, allowances or security.</li>
    </ul>

    <h2 id="data">10. Data protection</h2>
    <p>Our <a href="/privacy">privacy notice</a> explains how we use personal data. When our agents handle personal data for your business (for example the emails, calls, messages, call lists and leads they process), you are the controller and we are your processor, and we will:</p>
    <ul>
      <li>process that data only on your documented instructions, given through your settings and use of the service, unless the law requires otherwise;</li>
      <li>make sure our staff are bound by confidentiality, and keep appropriate security measures in place;</li>
      <li>use only the sub-processors listed in our privacy notice, tell you about changes to them, and give you the chance to object;</li>
      <li>help you respond to people's requests about their data, and with security, breach notification and impact assessments, as reasonably needed;</li>
      <li>tell you without undue delay after becoming aware of a personal data breach affecting your data;</li>
      <li>delete or return your data when the service ends, unless the law requires us to keep it; and</li>
      <li>give you the information you reasonably need to show compliance, and allow reasonable audits on notice.</li>
    </ul>
    <p>You confirm you have a lawful basis, and have given any notices needed, for the personal data you ask our agents to process.</p>

    <h2 id="ip">11. Intellectual property</h2>
    <p>You keep ownership of your content, brand assets and data, and you own the posts, replies and other output the agents create for you, as far as the law allows. You give us permission to use them only to provide the service. The website, the service, our software, name, logo and content belong to us or our licensors; you may not copy or reuse them commercially without our permission. If you send us feedback or ideas, we may use them freely.</p>

    <h2 id="service">12. Availability and changes</h2>
    <p>We work to keep the service available and reliable, but it may sometimes be unavailable, for example during maintenance or when a connected platform has problems. We may improve or change the service and its features; if a change significantly reduces what you pay for, we will tell you and you may cancel.</p>

    <h2 id="liability">13. Liability</h2>
    <ul>
      <li>Nothing in these terms limits liability for death or personal injury caused by negligence, for fraud, or any other liability that cannot be limited by law.</li>
      <li>We are not liable for loss of profits, revenue, business, goodwill or data, or for indirect or consequential loss.</li>
      <li>We are not liable for content you approved or allowed to be sent or published automatically, or for the acts of connected platforms.</li>
      <li>Our total liability in any 12 months is limited to the fees you paid us for the service in those 12 months.</li>
    </ul>

    <h2 id="end">14. Ending the service</h2>
    <p>You can cancel at any time as set out above, and close your account by emailing <?= $mail ?>. We may suspend or end your account if you seriously or repeatedly break these terms, do not pay, or if required by law, giving notice where we reasonably can. When the service ends, your agents stop and we delete your data as described in our privacy notice; please download anything you need first.</p>

    <h2 id="general">15. General</h2>
    <ul>
      <li>We may update these terms. We will tell customers by email at least 30 days before important changes take effect; continuing to use the service after that means you accept them.</li>
      <li>Neither of us is responsible for delays or failures caused by events outside reasonable control.</li>
      <li>You may not transfer your account without our agreement. If any part of these terms cannot be enforced, the rest still applies.</li>
      <li>A separate written agreement signed by both of us takes priority over these terms where they differ.</li>
      <li>These terms are governed by the law of England and Wales, and the courts of England and Wales have jurisdiction.</li>
    </ul>
    <p>Questions? Email <?= $mail ?>.</p>
  </div>
</section>

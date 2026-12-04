<?php
/*
 * Industry pages. 'agents' lists agent slugs from agents.php in recommended order.
 */
return [
    'accountants' => [
        'name' => 'Accountants and bookkeepers',
        'short' => 'Accountants',
        'headline' => 'More clients and fewer chasers for UK accounting practices',
        'intro' => 'Your team should spend January on returns, not on the phone, the inbox and the chase for missing records. Our agents take the repetitive work around the edges of your practice, and you approve anything that leaves your name on it.',
        'context_title' => 'Making Tax Digital is widening your market',
        'context' => [
            'Making Tax Digital for Income Tax applies to sole traders and landlords with qualifying income over £50,000 from 6 April 2026, over £30,000 from 6 April 2027, and over £20,000 from 6 April 2028.',
            'Each step brings in people who have never had to keep digital records or send quarterly updates. Many of them do not have an accountant yet.',
            'Mark can publish clear MTD explainers in your name, Scout can find newly registered businesses in your area, and Brian can collect quarterly records without the back-and-forth.',
        ],
        'pains' => [
            'Clients send records late, in pieces, over WhatsApp and email',
            'The phone rings all day in January and nobody can answer it',
            'Marketing stops completely during busy season',
            'New businesses in your area choose someone else before you hear about them',
        ],
        'agents' => ['luca', 'mark', 'scout', 'brian', 'grace'],
        'uses' => [
            ['Bookkeeping done for you', 'Luca turns bank statements into categorised bookkeeping, works in your clients\' portals and asks before anything is final.'],
            ['Records on WhatsApp', 'Brian collects the statements and receipts clients send on WhatsApp and keeps them with the conversation.'],
            ['New company outreach', 'Scout lists limited companies registered in your area this week and drafts a short welcome letter offering your start-up package.'],
            ['Deadline content', 'Mark schedules reminders and explainers before 31 January, VAT deadlines and MTD quarterly dates.'],
            ['Busy-season phone cover', 'Grace answers calls you cannot take, books callbacks and tells you who needs you most.'],
        ],
        'featured' => true,
    ],
    'solicitors' => [
        'name' => 'Solicitors and law firms',
        'short' => 'Solicitors',
        'headline' => 'Faster first responses for law firms, with every word approved',
        'intro' => 'Enquiries that wait go to the next firm on the list. Our agents respond quickly, gather the facts you need, and keep partners in control of anything that could be advice.',
        'pains' => [
            'New enquiries wait hours for a first reply',
            'Fee earners spend time on intake calls that go nowhere',
            'Clients chase for updates on matters that have not moved',
            'Thought leadership is planned every quarter and never published',
        ],
        'agents' => ['grace', 'brian', 'ray', 'mark'],
        'uses' => [
            ['Enquiry intake', 'Grace and Brian collect the essential facts and conflict-check details, then book a consultation with the right fee earner.'],
            ['Client correspondence', 'Ray sorts the inbox, flags urgent client emails and drafts replies for a fee earner to approve.'],
            ['Legal update posts', 'Mark turns new legislation and case news into posts for your partners to approve.'],
        ],
    ],
    'estate-agents' => [
        'name' => 'Estate and letting agents',
        'short' => 'Estate agents',
        'headline' => 'Answer every viewing request, even at 9pm on a Sunday',
        'intro' => 'Buyers and tenants enquire in the evenings and at weekends. Our agents respond immediately, qualify the enquiry, book viewings and keep landlords informed.',
        'pains' => [
            'Portal enquiries arrive out of hours and go cold',
            'Negotiators spend the day booking and rebooking viewings',
            'Landlords want regular updates nobody has time to write',
            'Local market posts are always on next week\'s list',
        ],
        'agents' => ['brian', 'grace', 'mark', 'max'],
        'uses' => [
            ['Viewing bookings', 'Brian replies to enquiries in minutes, asks your qualifying questions and books viewings into the diary.'],
            ['Viewing confirmations', 'Max calls applicants to confirm tomorrow\'s viewings and records who is coming.'],
            ['Local market content', 'Mark publishes local price and rental trend posts each week.'],
        ],
    ],
    'clinics' => [
        'name' => 'Clinics and private practices',
        'short' => 'Clinics',
        'headline' => 'Fewer missed calls and no-shows for private clinics',
        'intro' => 'Dental, physiotherapy, aesthetics and other private practices lose bookings to missed calls and forgotten appointments. Our agents keep the diary full and the front desk calm.',
        'pains' => [
            'Reception cannot answer the phone while checking patients in',
            'No-shows leave gaps in the diary',
            'Patients ask the same questions about prices and preparation',
            'Reviews and social posts are rarely looked after',
        ],
        'agents' => ['grace', 'brian', 'ray', 'mark'],
        'uses' => [
            ['Appointment line', 'Grace answers, books and reschedules appointments and sends a confirmation by text.'],
            ['Reminders', 'Max calls patients to confirm appointments and offers freed slots to your waiting list.'],
            ['Patient education', 'Mark publishes approved, non-clinical education posts each week.'],
        ],
    ],
    'recruitment' => [
        'name' => 'Recruitment agencies',
        'short' => 'Recruitment',
        'headline' => 'Know which companies are hiring before your competitors call them',
        'intro' => 'Hiring surges, funding rounds and new leaders are the moments companies need recruiters. Scout finds those moments and drafts the first message for your consultants.',
        'pains' => [
            'Consultants spend hours researching who might be hiring',
            'Candidate questions pile up in the inbox',
            'Job posts and market updates are inconsistent',
        ],
        'agents' => ['scout', 'ray', 'mark', 'max'],
        'uses' => [
            ['Hiring signals', 'Scout tracks hiring activity and leadership changes in your sectors and drafts outreach.'],
            ['Candidate emails', 'Ray sorts candidate emails, drafts replies and chases people who have gone quiet.'],
            ['Candidate callbacks', 'Max calls back applicants to confirm their interest and availability.'],
        ],
    ],
    'ecommerce' => [
        'name' => 'E-commerce and retail',
        'short' => 'E-commerce',
        'headline' => 'Support and content that keep up with your orders',
        'intro' => 'Where is my order, can I return this, do you have it in blue: the same questions every day. Our agents answer them instantly and keep your social channels busy.',
        'pains' => [
            'Support inboxes spike after every promotion',
            'Product content and social posts fall behind',
            'Competitor prices change without you noticing',
        ],
        'agents' => ['brian', 'ray', 'mark', 'grace'],
        'uses' => [
            ['Order emails', 'Ray drafts replies to order, delivery and returns emails from your own answers.'],
            ['Chat sales', 'Brian answers product questions on your website and WhatsApp.'],
            ['Phone orders', 'Grace answers the phone, handles common order questions and texts your shop link.'],
        ],
    ],
];

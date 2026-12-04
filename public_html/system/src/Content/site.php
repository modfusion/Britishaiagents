<?php
/*
 * Pricing, process steps and FAQs. Prices are starting points shown on the site:
 * review them before launch.
 */
return [
    'plans' => [
        [
            'name' => 'Single agent',
            'price' => 249,
            'setup' => 495,
            'for' => 'One job you want off your desk, done well.',
            'includes' => [
                'One agent configured to your workflow',
                'Approval queue for everything that goes out',
                'Connection to up to two of your tools',
                'Monthly performance report',
                'Support by email in UK business hours',
            ],
            'cta' => 'Book a free review',
        ],
        [
            'name' => 'Agent team',
            'price' => 649,
            'setup' => 1250,
            'for' => 'Several agents sharing what they know about your business.',
            'includes' => [
                'Up to three agents working together',
                'Shared knowledge base of your services, prices and policies',
                'CRM and calendar connections',
                'Monthly review call to improve results',
                'Priority support',
            ],
            'cta' => 'Book a free review',
            'featured' => true,
        ],
        [
            'name' => 'Custom build',
            'price' => null,
            'setup' => 3500,
            'for' => 'A bespoke agent for a workflow that is unique to you.',
            'includes' => [
                'Workflow mapping workshop',
                'Custom integrations with your systems',
                'Voice, chat or back-office agents',
                'Testing in a staging environment before launch',
                'Ongoing support plan',
            ],
            'cta' => 'Discuss your project',
        ],
    ],
    'steps' => [
        ['Free workflow review', 'A 20-minute call to find the work that costs you the most time and whether an agent can take it on.'],
        ['Workflow map', 'We write down every step, every rule and every point where a person must approve, and you sign it off.'],
        ['Build', 'We configure the agent with your services, your tone of voice and your answers, then test it on real examples.'],
        ['Connect', 'We link the agent to the tools you already use, such as your inbox, calendar, CRM or accounting software.'],
        ['Launch and improve', 'The agent goes live with approval switched on. We review results with you each month and widen what it handles as trust grows.'],
    ],
    'guardrails' => [
        ['You approve what matters', 'You decide which actions an agent may take by itself and which wait for a person.'],
        ['Every action is logged', 'See what each agent did, when and why, with the source it used.'],
        ['Hand-off to a person', 'Agents pass sensitive, unusual or unhappy conversations to your team straight away.'],
        ['UK GDPR in mind', 'We sign a data processing agreement, keep data to what the job needs, and choose providers that offer UK or EU data processing where available.'],
    ],
    'faqs' => [
        ['What is an AI agent?', 'Software that can carry out a task from start to finish: read information, make a decision using your rules, draft or take an action, and report back. Unlike a chatbot, it works through a whole workflow rather than only answering questions.'],
        ['Will it replace my staff?', 'Our agents take on repetitive work such as chasing, answering the same questions and first drafts, so your team can spend time on clients and judgement calls. Most clients use them to grow without hiring for admin.'],
        ['How long does it take to go live?', 'A standard agent such as Mark or Brian is usually live within two weeks of you approving the workflow map. Custom builds depend on the systems involved, and we give you a timeline before you commit.'],
        ['What happens if the agent gets something wrong?', 'Approval is switched on at launch, so drafts are checked before anything is sent. Every action is logged, and you can correct the agent so it learns your preference.'],
        ['Is my data safe?', 'We collect only what the workflow needs, sign a data processing agreement with you, use encrypted connections, and never use your data to train public AI models.'],
        ['Do I need to change my software?', 'No. We connect agents to the tools you already use wherever they offer a secure connection.'],
        ['Is there a contract?', 'Monthly plans run month to month after an initial three-month term, so we have time to tune the agent properly.'],
    ],
];

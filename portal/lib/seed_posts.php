<?php
/* Starter blog posts, added once during setup. Edit or delete them any time from Admin → Blog. */
declare(strict_types=1);

function seed_posts(): void
{
    if ((int) q('SELECT COUNT(*) FROM posts')->fetchColumn() > 0) return;
    $posts = [
        [
            'slug' => 'why-every-small-business-in-kolkata-needs-a-website',
            'title' => 'Why Every Small Business in Kolkata Needs a Website',
            'meta' => 'Still relying only on Facebook or word of mouth? Here is why a simple, professional website helps Kolkata businesses win more customers.',
            'excerpt' => 'Your customers search on Google before they visit, call or buy. Here is why a professional website matters for small businesses in Kolkata, and what it should include.',
            'body' => <<<'TXT'
Before people visit a shop, book a service or call a business, most of them search online first. They type what they need, look at what shows up, and decide in a few seconds who looks trustworthy. If your business does not appear, or appears only as a social media page with little information, that customer often goes to someone else.

This is true for a sweet shop in Halisahar, a coaching centre in Barrackpore, a clinic in Salt Lake or a consultant working from home. A website is no longer something only big companies need.

## A website works for you all day

Your shop closes at night. Your website does not. It answers the questions customers ask again and again: what you offer, where you are, when you are open and how to contact you. That saves you time on the phone and helps customers decide faster.

## Social media alone is not enough

Facebook and Instagram are great for staying in touch with people who already follow you. But:

- You do not control the platform, its rules or who sees your posts
- Posts get buried within days, so important information is hard to find
- Many people searching on Google will never see your page

A website is your own space on the internet. Social media brings people in; your website gives them everything they need to choose you.

## It builds trust

People judge a business by how it looks online. A clean, fast, mobile-friendly website with clear information, real photos and an easy way to contact you makes a small business look established and reliable.

## It helps you get found on Google

When someone searches for a service near them, Google shows websites that clearly explain what they offer and where. With good SEO (search engine optimisation), your website can appear for searches like "website design in Kolkata" or "tuition centre near me". A social media page alone rarely does this well.

## What a good small business website should include

1. A clear headline that says what you do and where
2. Your services or products, explained simply
3. Contact details, a WhatsApp button and a map
4. Real photos of your work, shop or team
5. Fast loading and a design that works well on phones
6. Basic SEO setup so Google can understand each page

## How DigitTech can help

At DigitTech we design and build modern, responsive websites for businesses, institutions and personal brands, and we can also help with SEO, content and digital marketing so the right people actually find your site.

If you are thinking about a website for your business, [talk to us on our contact page](contact.html). We will explain your options in simple language.
TXT
        ],
        [
            'slug' => 'seo-for-beginners-get-your-business-found-on-google',
            'title' => 'SEO for Beginners: How to Get Your Business Found on Google',
            'meta' => 'A simple, jargon-free guide to SEO for small business owners: keywords, Google Business Profile, content and the basics that help you rank.',
            'excerpt' => 'SEO sounds technical, but the basics are simple. This beginner guide explains how Google decides what to show and the practical steps that help your business appear.',
            'body' => <<<'TXT'
SEO stands for search engine optimisation. In simple words, it means making your website easy for Google to understand and useful for the people searching, so that Google is happy to show it.

You do not need to be technical to understand the basics. Here is how it works and what you can start doing today.

## How Google decides what to show

When someone searches, Google tries to show the most helpful and trustworthy pages for that search. It looks at many things, including:

- Whether your page clearly answers what the person is looking for
- Whether your website loads quickly and works well on phones
- Whether other trusted websites mention or link to you
- Whether your business information is consistent across the internet

## Step 1: Know your keywords

Keywords are the words your customers type into Google. Think like a customer. A bakery in Kolkata might target "birthday cake delivery Kolkata" or "eggless cake near me".

Write down 10 to 20 phrases your customers might search, then make sure your website has pages that clearly talk about those things.

## Step 2: Set up your Google Business Profile

For local businesses this is one of the most useful free steps. A Google Business Profile helps you appear on Google Maps and in the local results. Add:

1. Your correct business name, address and phone number
2. Opening hours and your main services
3. Real photos of your shop, work or team
4. Ask happy customers to leave honest reviews

## Step 3: Make each page clear

Every important page should have one main topic. Use a clear title, simple headings, and explain things in plain language. Include your city or area where it makes sense, for example "website development in Kolkata".

## Step 4: Publish helpful content regularly

Blog posts that answer your customers' real questions help Google see your website as useful and active. A clinic could write about "when to see a doctor for a fever", a coaching centre about "how to prepare for board exams". Helpful beats clever.

## Step 5: Keep your website fast and mobile-friendly

Most searches happen on phones. If your site is slow or hard to use on mobile, visitors leave, and Google notices. Compress images, use a modern design and test your site on your own phone.

## Be patient

SEO is not instant. It usually takes weeks to months to see steady results, and it works best when you keep improving. Avoid anyone who promises a "guaranteed number one ranking": nobody controls Google.

## Need help?

DigitTech provides SEO and SEO-friendly content that help websites rank higher and reach more people. If you want an expert to look at your website and suggest what to fix first, [contact our team](contact.html).
TXT
        ],
        [
            'slug' => 'what-is-ghostwriting-and-how-it-builds-your-personal-brand',
            'title' => 'What Is Ghostwriting? How It Builds Your Personal Brand',
            'meta' => 'Ghostwriting explained: how professionals publish books, articles and LinkedIn posts in their own voice, with complete confidentiality.',
            'excerpt' => 'Many leaders, doctors, founders and creators publish regularly without writing every word themselves. Here is how ghostwriting works and why it is completely normal.',
            'body' => <<<'TXT'
Ghostwriting means a professional writer creates content that is published under your name. The ideas, experience and opinions are yours; the writer helps you put them into clear, polished words.

It is far more common than most people think. Speeches, books, articles, newsletters and social media posts by busy professionals are often written with the help of a ghostwriter.

## Why people use a ghostwriter

- **Time:** running a business or practice leaves little time to write
- **Skill:** knowing your subject is different from writing about it in an engaging way
- **Consistency:** a personal brand grows when you publish regularly
- **Confidence:** a skilled writer helps you say what you mean, clearly

## What can be ghostwritten?

1. Books and e-books
2. Articles and blog posts
3. Speeches and presentations
4. LinkedIn posts and newsletters
5. Website "About" pages and personal brand content

## How the process works

A good ghostwriting process starts with listening. The writer learns about your work, your views and the way you speak. Then:

1. You share ideas, notes or voice recordings
2. The writer creates a draft in your voice
3. You review, add your thoughts and request changes
4. The final piece is published under your name

Your voice and your expertise stay at the centre. The writer's job is to make your message clear and consistent.

## Is ghostwriting honest?

Yes, when the ideas and expertise are genuinely yours. Leaders have always worked with speechwriters and editors. What matters is that you stand behind every word and that the content reflects your real knowledge and opinions.

## Confidentiality matters

Your ideas, drafts and the fact that you work with a writer should stay private. At DigitTech, ghostwriting is handled with complete confidentiality.

## How it builds your personal brand

When you share useful insights regularly, people begin to see you as an expert in your field. That brings opportunities: clients, invitations to speak, partnerships and trust. Ghostwriting makes it realistic to keep showing up, even when you are busy.

## Work with DigitTech

We write books, e-books, articles, blogs, speeches, LinkedIn posts and personal brand content in your voice. If you would like to grow your personal brand without spending hours writing, [get in touch with us](contact.html).
TXT
        ],
    ];
    $i = count($posts);
    foreach ($posts as $p) {
        $when = date('Y-m-d H:i:s', time() - ($i--) * 86400);
        q('INSERT INTO posts (slug, title, excerpt, body, meta_description, status, published_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$p['slug'], $p['title'], $p['excerpt'], $p['body'], $p['meta'], 'published', $when, $when, $when]);
    }
}

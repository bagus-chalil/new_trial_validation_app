# Chatbot manual (`resources/ai/guides`)

One PHP file per module; the file name is the area. Every file returns `slug => guide`. The chatbot shows
the text exactly as written here, so it must match the app: menu names, buttons and rules come from the code
(`lang/{id,en,ko}`, FormRequests, policies), not from memory. Slugs are unique over all files.

```php
return [
    'add_customer' => [
        'link' => 'master-data.customers.index', // named GET route without required parameters, or null
        'can' => 'add-customers',                // Gate (no model) that decides whether the asker may do this, or null
        'title' => ['id' => 'Menambah customer', 'en' => 'Add a customer', 'ko' => '...'],
        'ask' => [                               // how people really ask; the FIRST one is shown as a clickable question
            'id' => ['Bagaimana cara menambah customer?', 'customer belum ada di daftar', 'input pelanggan baru'],
            'en' => ['How do I add a customer?'],
            'ko' => ['고객사는 어떻게 추가하나요?'],
        ],
        'who' => ['id' => 'QA, PRNI, dan Admin', 'en' => '...', 'ko' => '...'],   // optional
        'text' => ['id' => '...'],                // optional: short explanation (needed when there are no steps)
        'steps' => ['id' => ['Buka menu Master Data > Customer & Brand.', '...'], 'en' => [...], 'ko' => [...]],
        'notes' => ['id' => ['Nama customer harus unik.'], 'en' => [...], 'ko' => [...]],   // optional
        'related' => ['edit_customer'],           // optional: max 3 slugs
    ],
];
```

Rules, checked by `tests/Feature/BotGuideLibraryTest.php` (run one area with `--filter=<area>`):

- id, en and ko are all present, with the same number of steps and notes.
- id 3-8 wordings in `ask`, en 2+, ko 1+. Each wording must lead to its own guide.
- Max 9 steps, one action per step; the whole answer in one language stays under 1,400 characters.
- No names of people, e-mail addresses, passwords, server addresses or internal code names.

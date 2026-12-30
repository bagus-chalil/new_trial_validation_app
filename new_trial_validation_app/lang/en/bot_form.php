<?php

// Forms the chatbot fills in by asking (App\Services\Ai\Bot\Forms). Every key must exist in id/en/ko.
return [
    'started' => 'All right, let us fill it in together here: :title.',
    'confirm' => 'Please check the details. If they are right, press Save. If something is wrong, press Change on that line or simply write the correction.',
    'confirm_unclear' => 'I could not tell which part you want to change. Press Change on that line, or write for example "the code is KKI-MJU".',
    'cancelled' => 'All right, cancelled. Nothing was saved.',
    'expired' => 'This form was open for too long and has been closed. Nothing was saved. Please start again.',
    'required' => 'This part is required.',
    'not_found' => 'I could not find ":value". Try another word or choose from the list.',
    'choose_one' => 'Several match. Please choose one.',
    'save_failed' => 'The data was not saved because something went wrong. Press Save once more. If it still fails, use the page itself.',

    'forms' => [
        'add_customer' => [
            'title' => 'Add customer',
            'denied' => 'Your account cannot add customers yet. Please ask PRNI, QA or an Admin.',
            'fields' => [
                'code' => ['label' => 'Customer code', 'ask' => 'What is the customer code?', 'hint' => 'A short form of the company name, such as AIT or KKI-CES. Letters, numbers and hyphens only.'],
                'name' => ['label' => 'Company name', 'ask' => 'What is the full company name?', 'hint' => 'Write it as on official documents, such as PT Avo Innovation Technology.'],
                'brands' => ['label' => 'Brands', 'ask' => 'Which brands does it own?', 'hint' => 'Separate several brands with commas. You can skip this and add them later.'],
            ],
            'same_code' => 'Code :code is already used by: :names. Sharing a code is allowed, but please make sure this is not the same customer.',
            'done' => 'Customer :name (:code) has been saved and can be chosen in other forms right away.',
            'link' => 'View in Customer & Brand',
        ],
        'add_brand' => [
            'title' => 'Add brand',
            'denied' => 'Your account cannot add brands yet. Please ask PRNI, QA or an Admin.',
            'fields' => [
                'customer' => ['label' => 'Customer', 'ask' => 'Which customer owns this brand?', 'hint' => 'Write part of the customer name or code and I will look it up.'],
                'brand' => ['label' => 'Brand name', 'ask' => 'What is the brand name?', 'hint' => 'One brand at a time. You can add more afterwards.'],
            ],
            'exists' => 'Brand :brand is already registered for this customer, so there is no need to add it again.',
            'done' => 'Brand :brand has been added to :name.',
            'link' => 'View in Customer & Brand',
        ],
        'submit_improvement' => [
            'title' => 'Submit improvement',
            'denied' => 'Your account is view-only and cannot submit improvements.',
            'fields' => [
                'title' => ['label' => 'Title', 'ask' => 'What is the title of your idea?', 'hint' => 'Short and clear, such as "Bottle caps often tilt on line 3".'],
                'issue' => ['label' => 'Problem', 'ask' => 'What is the problem today?', 'hint' => 'Describe where, when and how often it happens.'],
                'background' => ['label' => 'Background', 'ask' => 'How does it work today?', 'hint' => 'For example the current way of working and since when the problem occurs.'],
                'purpose' => ['label' => 'Purpose', 'ask' => 'What result do you expect?', 'hint' => 'You can skip this.'],
                'department' => ['label' => 'Department', 'ask' => 'Which department is this idea from?', 'hint' => ''],
                'type' => ['label' => 'Type', 'ask' => 'What type of improvement is it?', 'hint' => 'You can skip this; PIE will decide.'],
            ],
            'done' => '":title" is filled in but not submitted yet. Open the form, add a photo or video of the actual condition, then click Submit.',
            'link' => 'Open the form and add photos',
        ],
        'fill_weighing' => [
            'title' => 'Enter weighing results',
            'denied' => 'Your account cannot enter weighing results. The person who created the trial does this.',
            'no_trial' => 'There is no trial you can enter weights for. It has to be your own trial with status Draft or Need Revision.',
            'fields' => [
                'trial' => ['label' => 'Trial', 'ask' => 'Which trial?', 'hint' => 'Choose from the list, or write part of its code or product name.'],
                'section' => ['label' => 'Section', 'ask' => 'Which section was weighed?', 'hint' => ''],
                'samples' => ['label' => 'Sample weights (grams)', 'ask' => 'Write or paste all sample weights.', 'hint' => 'Separate them with spaces or new lines, such as: 2.14 2.15 2.16. You can paste straight from Excel.'],
            ],
            'sections' => ['Packaging' => 'Packaging (empty pack)', 'Filling' => 'Filling (after filling)'],
            'section_unclear' => 'Choose Packaging or Filling.',
            'stats' => ':count samples, average :avg, lowest :min, highest :max',
            'replaces' => 'This section already has :count samples. Saving replaces them with the new numbers.',
            'not_a_number' => '":value" is not a weight. Correct it and send all the numbers again.',
            'ambiguous' => '":value" can be read in two ways. Separate the numbers with spaces and send them all again.',
            'empty' => 'I found no numbers. Example: 2.14 2.15 2.16.',
            'too_many' => 'At most :max samples at a time.',
            'done' => ':count samples for :section have been saved to :code.',
            'link_packaging' => 'Continue to Filling',
            'link_filling' => 'Continue to photo attachments',
        ],
    ],
];

<?php

namespace App\Support;

/**
 * The built-in greetings. One with a "date" (month-day) can go out by itself every year; the others
 * follow the moon or are announced each year, so an admin sends them from System > Greetings.
 * They are ordinary email templates (App\Support\EmailTemplates), edited in the same editor.
 */
class GreetingTemplates
{
    public const GROUP = 'greeting';

    public static function definitions(): array
    {
        $hello = '<p>Dear {$client_name},</p>';
        $sign = '<p>{$signature}</p>';
        $make = fn (string $name, string $subject, string $body, ?string $date = null) => [
            'group' => self::GROUP, 'name' => $name, 'subject' => $subject, 'body' => $hello.$body.$sign, 'fields' => ['year'], 'date' => $date,
            'description' => $date ? 'Can go out by itself every year on this date.' : 'Sent when you press Send now.',
            // Off until an admin has read the wording and turned it on.
            'default_active' => false,
        ];

        return [
            'greeting_new_year' => $make('English New Year', 'Happy New Year {$year} from {$company_name}',
                '<p><strong>Happy New Year {$year}!</strong></p><p>Thank you for being with us. We wish you, your family and your business good health, happiness and success in the year ahead.</p>', '01-01'),
            'greeting_language_day' => $make('International Mother Language Day', 'Remembering the language martyrs - 21 February',
                '<p>আমার ভাইয়ের রক্তে রাঙানো একুশে ফেব্রুয়ারি, আমি কি ভুলিতে পারি।</p><p>On International Mother Language Day, we remember with deep respect the martyrs who gave their lives for our mother language.</p>', '02-21'),
            'greeting_independence_day' => $make('Independence Day', 'Happy Independence Day of Bangladesh',
                '<p><strong>মহান স্বাধীনতা দিবসের শুভেচ্ছা।</strong></p><p>On 26 March, we remember with respect everyone who gave their lives for our independence. We wish you a happy Independence Day.</p>', '03-26'),
            'greeting_victory_day' => $make('Victory Day', 'Happy Victory Day of Bangladesh',
                '<p><strong>মহান বিজয় দিবসের শুভেচ্ছা।</strong></p><p>On 16 December, we honour the heroes of 1971 whose sacrifice gave us our victory. We wish you a happy Victory Day.</p>', '12-16'),
            'greeting_christmas' => $make('Christmas', 'Merry Christmas from {$company_name}',
                '<p><strong>Merry Christmas!</strong></p><p>We wish you and your family a season full of peace, joy and good moments together.</p>', '12-25'),

            'greeting_ramadan' => $make('Ramadan', 'Ramadan Mubarak from {$company_name}',
                '<p><strong>রমজান মোবারক!</strong></p><p>পবিত্র মাহে রমজান আপনার ও আপনার পরিবারের জীবনে শান্তি, রহমত ও বরকত নিয়ে আসুক।</p><p>May this holy month bring peace, mercy and blessings to you and your family.</p>'),
            'greeting_eid_ul_fitr' => $make('Eid-ul-Fitr', 'Eid Mubarak from {$company_name}',
                '<p><strong>ঈদ মোবারক!</strong></p><p>পবিত্র ঈদুল ফিতর আপনার ও আপনার পরিবারের জীবনে আনন্দ, শান্তি ও সমৃদ্ধি বয়ে আনুক।</p><p>We wish you and your loved ones a joyful Eid-ul-Fitr.</p>'),
            'greeting_eid_ul_adha' => $make('Eid-ul-Adha', 'Eid-ul-Adha Mubarak from {$company_name}',
                '<p><strong>ঈদ মোবারক!</strong></p><p>ত্যাগের মহিমায় উজ্জ্বল হোক আপনার ঈদ। আপনাকে ও আপনার পরিবারকে পবিত্র ঈদুল আজহার শুভেচ্ছা।</p><p>We wish you and your family a blessed Eid-ul-Adha.</p>'),
            'greeting_pohela_boishakh' => $make('Bengali New Year (Pohela Boishakh)', 'শুভ নববর্ষ - {$company_name}',
                '<p><strong>শুভ নববর্ষ!</strong></p><p>নতুন বছর আপনার ও আপনার পরিবারের জীবনে নিয়ে আসুক সুখ, শান্তি ও সাফল্য।</p><p>We wish you a happy and prosperous Bengali New Year.</p>'),
            'greeting_durga_puja' => $make('Durga Puja', 'Happy Durga Puja from {$company_name}',
                '<p><strong>শারদীয় দুর্গাপূজার শুভেচ্ছা!</strong></p><p>উৎসবের আনন্দে ভরে উঠুক আপনার ও আপনার পরিবারের প্রতিটি দিন।</p><p>We wish you and your family a joyful Durga Puja.</p>'),
        ];
    }
}

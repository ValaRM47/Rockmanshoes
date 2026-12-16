/* ============================================================================
   Brand -> model hierarchy for the repair form (repair.html), in Farsi.

   Each brand key must match the brand <option> values in repair.html exactly.
   A brand with an empty list skips the model dropdown and shows a free-text
   field instead. Every non-empty list automatically gets a trailing "دیگر"
   option, so a customer whose model is not listed can still type it in.

   Source: Climbing_shoes_after_2020.csv (Lavan excluded), transliterated to
   Farsi; Rockman added by hand.
   ========================================================================== */
window.ROCKMAN_REPAIR_MODELS = {
    'راکمن': [
        'امگا'
    ],
    'لس پورتیوا': [
        'کوبو',                         // Kubo
        'تی‌سی پرو',                    // TC Pro
        'مانترا',                       // Mantra
        'اسکواما وگان',                 // Skwama Vegan
        'تارانتولا بولدر',              // Tarantula Boulder
        'تارانتولا ان‌ام',              // Tarantula NM
        'میسترال',                      // Mistral
        'میورا وی‌اس',                  // Miura VS
        'تی‌سی اکستریم',                // TC Extreme
        'کاتانا',                       // Katana
        'ماندالا',                      // Mandala
        'فوتورا (۲۰۲۴)',                // Futura (2024)
        'جینیوس',                       // Genius
        'اوندرا کامپ',                  // Ondra Comp
        'اسکواما لایت',                 // Skwama Lite
        'سولوشن کامپ جونیور',           // Solution Comp JR
        'هایپر ایزی',                   // HyperEZ
        'تی‌ایکس ستر',                  // TX Setter
        'سولوشن (نسخه جدید)',           // Solution (new version)
        'سولوشن کامپ (نسخه جدید)'       // Solution Comp (new version)
    ],
    'اسکارپا': [
        'بوستیک',                       // Boostic
        'ماگو',                         // Mago
        'اینستینکت اس',                 // Instinct S
        'کوانتیکس اس‌اف',               // Quantix SF
        'دراگو کید',                    // Drago Kid
        'ویپور (بنددار)',               // Vapor (lace)
        'ولوچه ال',                     // Veloce L
        'ویپور اس',                     // Vapor S
        'جنریتور',                      // Generator
        'جنریتور مید',                  // Generator Mid
        'آرپیا وی',                     // Arpia V
        'جنریتور وی',                   // Generator V
        'اوریجین وی‌اس',                // Origin VS
        'فورس',                         // Force
        'رفلکس وی‌اس',                  // Reflex VS
        'بوستیک آر',                    // Boostic R
        'دراگو ایکس‌تی',                // Drago XT
        'ویپور وی ال‌وی',               // Vapor V LV
        'فوریا ایر',                    // Furia Air
        'ولوچه وی',                     // Veloce V
        'هلیکس',                        // Helix
        'بلک‌برد'                       // Blackbird
    ],
    'فایو تن': [
        'های‌انگل پرو کامپتیشن',        // Hiangle Pro Competition
        'کراو',                         // Crawe
        'کیریگامی رنتال',               // Kirigami Rental
        'نیاد × برین دد'                // NIAD x Brain Dead
    ],
    'اکان': [
        'ادونسر کیو‌سی',                // Advancer QC
        'سیگما',                        // Sigma
        'آیریس',                        // Iris
        'دایموند اس',                   // Diamond S
        'جت اس',                        // Jett S
        'جت کیو‌سی',                    // Jett QC
        'جت ال‌یو',                     // Jett LU
        'ریبیت',                        // Ribbit
        'دایموند اس اچ‌وی'              // Diamond S HV
    ],
    'تنایا': [
        'تانتا',                        // Tanta
        'تانتا بنددار',                 // Tanta Laces
        'ایندالو',                      // Indalo
        'آروما'                         // Aruma
    ],
    'ایولو': [
        'گشیدو / گشیدو لیس',            // Geshido / Geshido Lace
        'شمن',                          // Shaman
        'شمن لیس',                      // Shaman Lace
        'شمن پرو',                      // Shaman Pro
        'یوسمیتی بام',                  // Yosemite Bum
        'زنیست پرو',                    // Zenist Pro
        'وی۶',                          // V6
        'فانتوم پرو',                   // Phantom Pro
        'شمن ۲اس',                      // Shaman 2S
        'زنیست (۲۰۲۶)',                 // Zenist (2026)
        'وی۶ (۲۰۲۶)',                   // V6 (2026)
        'شمن ترنس'                      // Shaman Trance
    ],
    'رد چیلیز': [
        'مگنت',                         // Magnet
        'اسپیریت',                      // Spirit
        'سنسور',                        // Sensor
        'فیوژن',                        // Fusion
        'ونتیک ایر لیس',                // Ventic Air Lace
        'کلو',                          // Clue
        'ونتیک ایر',                    // Ventic Air
        'ولتاژ ایکس',                   // Voltage X
        'ولتاژ (۳)',                    // Voltage (III)
        'مگنت لیس',                     // Magnet Lace
        'سیرکویت ۲',                    // Circuit II
        'شارژر ۲'                       // Charger II
    ]
};

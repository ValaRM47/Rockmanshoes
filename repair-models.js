/* ============================================================================
   Brand -> model hierarchy for the repair form (repair.html).

   Each brand key must match the brand <option> values in repair.html exactly.
   A brand with an empty list skips the model dropdown and shows a free-text
   field instead. Every non-empty list automatically gets a trailing "دیگر"
   option, so a customer whose model is not listed can still type it in.

   Source: Climbing_shoes_after_2020.csv (Lavan excluded); Rockman added by hand.
   ========================================================================== */
window.ROCKMAN_REPAIR_MODELS = {
    'راکمن': [
        "OMEGA"
    ],
    'لس پورتیوا': [
        "Kubo",
        "TC Pro",
        "Mantra",
        "Skwama Vegan",
        "Tarantula Boulder",
        "Tarantula NM",
        "Mistral",
        "Miura VS",
        "TC Extreme",
        "Katana",
        "Mandala",
        "Futura (2024)",
        "Genius",
        "Ondra Comp",
        "Skwama Lite",
        "Solution Comp JR",
        "HyperEZ",
        "TX Setter",
        "Solution (new version)",
        "Solution Comp (new version)"
    ],
    'اسکارپا': [
        "Boostic",
        "Mago",
        "Instinct S",
        "Quantix SF",
        "Drago Kid",
        "Vapor (lace)",
        "Veloce L",
        "Vapor S",
        "Generator",
        "Generator Mid",
        "Arpia V",
        "Generator V",
        "Origin VS",
        "Force",
        "Reflex VS",
        "Boostic R",
        "Drago XT",
        "Vapor V LV",
        "Furia Air",
        "Veloce V",
        "Helix",
        "Blackbird"
    ],
    'فایو تن': [
        "Hiangle Pro Competition",
        "Crawe",
        "Kirigami Rental",
        "NIAD x Brain Dead"
    ],
    'اکان': [
        "Advancer QC",
        "Sigma",
        "Iris",
        "Diamond S",
        "Jett S",
        "Jett QC",
        "Jett LU",
        "Ribbit",
        "Diamond S HV"
    ],
    'تنایا': [
        "Tanta",
        "Tanta Laces",
        "Indalo",
        "Aruma"
    ],
    'ایولو': [
        "Geshido / Geshido Lace",
        "Shaman",
        "Shaman Lace",
        "Shaman Pro",
        "Yosemite Bum",
        "Zenist Pro",
        "V6",
        "Phantom Pro",
        "Shaman 2S",
        "Zenist (2026)",
        "V6 (2026)",
        "Shaman Trance"
    ],
    'رد چیلیز': [
        "Magnet",
        "Spirit",
        "Sensor",
        "Fusion",
        "Ventic Air Lace",
        "Clue",
        "Ventic Air",
        "Voltage X",
        "Voltage (III)",
        "Magnet Lace",
        "Circuit II",
        "Charger II"
    ]
};

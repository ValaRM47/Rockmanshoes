/* ============================================================================
   Brand -> model hierarchy for the repair form (repair.html).

   Each brand key must match the brand <option> values in repair.html exactly.
   A brand with an empty list skips the model dropdown and shows a free-text
   field instead. Every non-empty list automatically gets a trailing "دیگر"
   option, so a customer whose model is not listed can still type it in.

   TODO: fill in from the brand/model CSV.
   ========================================================================== */
window.ROCKMAN_REPAIR_MODELS = {
    'راکمن': ['OMEGA'],
    'لس پورتیوا': [],
    'اسکارپا': [],
    'لاوان': [],
    'فایو تن': [],
    'اکان': [],
    'تنایا': [],
    'ایولو': [],
    'رد چیلیز': []
};

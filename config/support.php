<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Support bot matnlari
    |--------------------------------------------------------------------------
    */
    'messages' => [
        'welcome' => env(
            'SUPPORT_WELCOME_TEXT',
            "Assalomu alaykum! 👋\n\n<b>Avto Vodiy</b> qo'llab-quvvatlash xizmatiga xush kelibsiz.\nSavolingiz yoki muammoingizni shu yerga yozing — tez orada javob beramiz."
        ),
        'received' => env(
            'SUPPORT_RECEIVED_TEXT',
            '✅ Xabaringiz qabul qilindi. Operator tez orada javob beradi.'
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin panel — tayyor javoblar
    |--------------------------------------------------------------------------
    */
    'quick_replies' => [
        'Assalomu alaykum! Qanday yordam bera olaman?',
        'Rahmat, murojaatingiz qabul qilindi. Tez orada hal qilamiz.',
        'Iltimos, telefon raqamingizni yozib qoldiring.',
        'Muammo hal qilindi ✅ Ilovani qayta ochib ko\'ring.',
        'E\'loningiz moderatsiyadan o\'tdi.',
        'Murojaatingiz uchun rahmat! Yana savollar bo\'lsa, yozing.',
    ],

];

<?php

namespace App\Support;

/**
 * UK phone normalisation for wa.me / WhatsApp deep links.
 *
 * WhatsApp only opens a chat if the number is the account's real international
 * number with NO leading zero and NO plus. The classic "this number is not on
 * WhatsApp" error is almost always a formatting slip in the STORED number, not a
 * missing account — most often the very common "+44 (0)7700 900123" style, which
 * a naive strip turns into 4407700900123 (a stray 0 after the 44). This handles
 * those cases centrally.
 */
class Phone
{
    /**
     * Return the number as international digits for wa.me (e.g. 447700900123),
     * or null if there aren't enough digits to be a real number.
     */
    public static function wa(?string $number): ?string
    {
        $raw = trim((string) $number);
        $d = preg_replace('/\D/', '', $raw); // digits only — drops +, (), spaces, dashes
        if ($d === '' || strlen($d) < 7) {
            return null;
        }

        // A "+" before the first digit ("+47 406 12 345", "(+354) 611 1234", "Tel: +65 …")
        // or a 00 access prefix means the country code is already there. Such a number
        // must never go through the ten-digit UK / US guesses below: +47 40612345 is
        // Norway, not +1 474…, and +354 6111234 is Iceland, not +44 354….
        $intl = str_contains(substr($raw, 0, strcspn($raw, '0123456789')), '+');
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
            $intl = true;
        }
        if ($intl) {
            // Ten digits after a "+7" can't be Russian (they have eleven): a UK mobile
            // typed as "+7700 900123" keeps being read as one, as it always was.
            return strlen($d) === 10 && $d[0] === '7' ? '44'.$d : self::dropTrunkZero($d);
        }

        // National trunk 0 → UK country code (07700… → 447700…).
        if (str_starts_with($d, '0')) {
            return '44'.substr($d, 1);
        }

        // Ten bare digits are NEVER a UK number (directors, 16 Dec 2026: UK numbers
        // have eleven, starting 0). They're a US/Canada/Caribbean number without its
        // +1 when the area code is real and the exchange is valid (2-9): New York
        // 2125550123 → +1 212…. Anything else can't be placed: null, so it is kept as
        // typed and problem() asks for the 0 or the country code.
        if (strlen($d) === 10) {
            $area = substr($d, 0, 3);
            $nanp = isset(PhoneAreaCodes::NANP[$area]) || isset(self::NANP_OTHER[$area])
                || in_array($area, ['800', '833', '844', '855', '866', '877', '888'], true);

            // Only when it can't ALSO be a UK number missing its 0: Google's own data
            // shows 42% of UK mobiles typed without the 0 are valid US numbers too
            // (7737 123456 = UK mobile or Chicago), so those are never guessed.
            return $nanp && preg_match('/^[2-9]\d{2}[2-9]/', $d) && ! preg_match(self::UK_WITHOUT_ZERO, $d)
                ? '1'.$d : null;
        }

        // Typed with its country code but no "+" (447700900123, 4407700900123,
        // 353860889895): drop a stray trunk 0 after the code.
        return self::dropTrunkZero($d);
    }

    /**
     * The first digits a UK number can have once its leading 0 is dropped (Ofcom
     * allocations: 01, 020/023/024/028/029, 03, 055/056, 07, 0800/0808, 0842-0845,
     * 0870-0873, 090/091, 098). Ten bare digits starting any other way are not UK.
     */
    private const UK_WITHOUT_ZERO = '/^(1|20[013478]|23[0189]|24[017]|28|29[0-2]|3[0347]|5[56]|7|80[08]|84[2-5]|87[0-3]|9[01]|98[0-49])/';

    /**
     * International digits with a national trunk 0 written after the country code
     * ("+44 (0)7700…", "+33 (0)6…", "0049 030…") → that 0 dropped, as it is never
     * dialled from abroad. Italy (+39) keeps it: there the 0 is part of the number.
     */
    private static function dropTrunkZero(string $d): string
    {
        foreach (self::allCodes() as $code => $_region) {
            $code = (string) $code;
            if (str_starts_with($d, $code)) {
                return $code !== '39' && ($d[strlen($code)] ?? '') === '0'
                    ? $code.substr($d, strlen($code) + 1)
                    : $d;
            }
        }

        return $d;
    }

    /**
     * A non-UK number — the driver's masked line can't bridge it and WhatsApp
     * won't match a foreign number, so these customers must liaise through the
     * office. True only when we have a usable number that normalises to a country
     * code other than 44.
     */
    public static function isForeign(?string $number): bool
    {
        $wa = self::wa($number);

        return $wa !== null && ! str_starts_with($wa, '44');
    }

    /**
     * Common country dialling codes → ISO region, longest-first so 353 matches
     * before 35, 1 last. Enough to recognise the numbers CET actually sees
     * (UK + Ireland + the usual European/holiday destinations); unknown codes
     * still format as a clean "+<code> …", just without a region label.
     */
    private const CODES = [
        '353' => 'IE', '351' => 'PT', '352' => 'LU', '356' => 'MT', '357' => 'CY',
        '358' => 'FI', '359' => 'BG', '350' => 'GI', '355' => 'AL', '354' => 'IS',
        '971' => 'AE', '974' => 'QA', '966' => 'SA', '968' => 'OM', '961' => 'LB',
        '44' => 'GB', '33' => 'FR', '34' => 'ES', '49' => 'DE', '39' => 'IT',
        '31' => 'NL', '32' => 'BE', '41' => 'CH', '43' => 'AT', '45' => 'DK',
        '46' => 'SE', '47' => 'NO', '48' => 'PL', '30' => 'GR', '36' => 'HU',
        '40' => 'RO', '90' => 'TR', '91' => 'IN', '92' => 'PK', '61' => 'AU',
        '64' => 'NZ', '27' => 'ZA', '20' => 'EG', '1' => 'US',
    ];

    /**
     * Further dialling codes recognised for showing where a number is from (not in
     * the booking form's picker). ITU codes never prefix one another, so the
     * longest-first match in split() is unambiguous.
     *
     * @var array<string, array{0: string, 1: string}> code => [ISO region, name]
     */
    private const MORE_CODES = [
        '7' => ['RU', 'Russia'], '51' => ['PE', 'Peru'], '52' => ['MX', 'Mexico'], '54' => ['AR', 'Argentina'],
        '55' => ['BR', 'Brazil'], '56' => ['CL', 'Chile'], '57' => ['CO', 'Colombia'], '58' => ['VE', 'Venezuela'],
        '60' => ['MY', 'Malaysia'], '62' => ['ID', 'Indonesia'], '63' => ['PH', 'Philippines'], '65' => ['SG', 'Singapore'],
        '66' => ['TH', 'Thailand'], '81' => ['JP', 'Japan'], '82' => ['KR', 'South Korea'], '84' => ['VN', 'Vietnam'],
        '86' => ['CN', 'China'], '93' => ['AF', 'Afghanistan'], '94' => ['LK', 'Sri Lanka'], '98' => ['IR', 'Iran'],
        '212' => ['MA', 'Morocco'], '213' => ['DZ', 'Algeria'], '216' => ['TN', 'Tunisia'], '233' => ['GH', 'Ghana'],
        '234' => ['NG', 'Nigeria'], '251' => ['ET', 'Ethiopia'], '252' => ['SO', 'Somalia'], '254' => ['KE', 'Kenya'],
        '255' => ['TZ', 'Tanzania'], '256' => ['UG', 'Uganda'], '263' => ['ZW', 'Zimbabwe'], '370' => ['LT', 'Lithuania'],
        '371' => ['LV', 'Latvia'], '372' => ['EE', 'Estonia'], '380' => ['UA', 'Ukraine'], '381' => ['RS', 'Serbia'],
        '385' => ['HR', 'Croatia'], '386' => ['SI', 'Slovenia'], '420' => ['CZ', 'Czech Republic'], '421' => ['SK', 'Slovakia'],
        '852' => ['HK', 'Hong Kong'], '880' => ['BD', 'Bangladesh'], '962' => ['JO', 'Jordan'], '964' => ['IQ', 'Iraq'],
        '965' => ['KW', 'Kuwait'], '972' => ['IL', 'Israel'], '973' => ['BH', 'Bahrain'],
    ];

    /**
     * +1 area codes outside the US and Canada (the Caribbean and US territories),
     * which the area-code table doesn't name: Jamaica is +1 876, not "United States".
     *
     * @var array<string, array{0: string, 1: string}> area code => [ISO region, name]
     */
    private const NANP_OTHER = [
        '242' => ['BS', 'Bahamas'], '246' => ['BB', 'Barbados'], '264' => ['AI', 'Anguilla'], '268' => ['AG', 'Antigua and Barbuda'],
        '284' => ['VG', 'British Virgin Islands'], '340' => ['VI', 'US Virgin Islands'], '345' => ['KY', 'Cayman Islands'],
        '441' => ['BM', 'Bermuda'], '473' => ['GD', 'Grenada'], '649' => ['TC', 'Turks and Caicos Islands'],
        '658' => ['JM', 'Jamaica'], '876' => ['JM', 'Jamaica'], '664' => ['MS', 'Montserrat'], '670' => ['MP', 'Northern Mariana Islands'],
        '671' => ['GU', 'Guam'], '684' => ['AS', 'American Samoa'], '721' => ['SX', 'Sint Maarten'], '758' => ['LC', 'Saint Lucia'],
        '767' => ['DM', 'Dominica'], '784' => ['VC', 'Saint Vincent and the Grenadines'], '787' => ['PR', 'Puerto Rico'],
        '939' => ['PR', 'Puerto Rico'], '809' => ['DO', 'Dominican Republic'], '829' => ['DO', 'Dominican Republic'],
        '849' => ['DO', 'Dominican Republic'], '868' => ['TT', 'Trinidad and Tobago'], '869' => ['KN', 'Saint Kitts and Nevis'],
    ];

    /** Every recognised dialling code => ISO region, longest code first. */
    private static function allCodes(): array
    {
        static $all = null;
        if ($all === null) {
            $all = self::CODES;
            foreach (self::MORE_CODES as $code => [$iso, $_name]) {
                $all[(string) $code] = $iso;
            }
            uksort($all, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        }

        return $all;
    }

    /** A country's name from its ISO region, from either list. */
    private static function countryName(?string $region): ?string
    {
        if ($region === null) {
            return null;
        }
        if (isset(self::COUNTRIES[$region])) {
            return self::COUNTRIES[$region][0];
        }
        foreach (self::MORE_CODES as [$iso, $name]) {
            if ($iso === $region) {
                return $name;
            }
        }
        foreach (self::NANP_OTHER as [$iso, $name]) {
            if ($iso === $region) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Countries offered in the booking form's phone picker (ETO-style flag +
     * dialling code). UK first, then the ones CET actually sees, A–Z.
     *
     * @var array<string, array{0: string, 1: string}> ISO region => [name, dial code]
     */
    public const COUNTRIES = [
        'GB' => ['United Kingdom', '44'], 'IE' => ['Ireland', '353'], 'US' => ['United States', '1'],
        'CA' => ['Canada', '1'], 'AL' => ['Albania', '355'], 'AU' => ['Australia', '61'],
        'AT' => ['Austria', '43'], 'BE' => ['Belgium', '32'], 'BG' => ['Bulgaria', '359'],
        'CY' => ['Cyprus', '357'], 'DK' => ['Denmark', '45'], 'EG' => ['Egypt', '20'],
        'FI' => ['Finland', '358'], 'FR' => ['France', '33'], 'DE' => ['Germany', '49'],
        'GI' => ['Gibraltar', '350'], 'GR' => ['Greece', '30'], 'HU' => ['Hungary', '36'],
        'IS' => ['Iceland', '354'], 'IN' => ['India', '91'], 'IT' => ['Italy', '39'],
        'LB' => ['Lebanon', '961'], 'LU' => ['Luxembourg', '352'], 'MT' => ['Malta', '356'],
        'NL' => ['Netherlands', '31'], 'NZ' => ['New Zealand', '64'], 'NO' => ['Norway', '47'],
        'OM' => ['Oman', '968'], 'PK' => ['Pakistan', '92'], 'PL' => ['Poland', '48'],
        'PT' => ['Portugal', '351'], 'QA' => ['Qatar', '974'], 'RO' => ['Romania', '40'],
        'SA' => ['Saudi Arabia', '966'], 'ZA' => ['South Africa', '27'], 'ES' => ['Spain', '34'],
        'SE' => ['Sweden', '46'], 'CH' => ['Switzerland', '41'], 'TR' => ['Turkey', '90'],
        'AE' => ['United Arab Emirates', '971'],
    ];

    /** The flag emoji for an ISO region (GB → 🇬🇧). */
    public static function flag(string $region): string
    {
        $region = strtoupper($region);
        if (! preg_match('/^[A-Z]{2}$/', $region)) {
            return '';
        }

        return mb_chr(0x1F1E6 + ord($region[0]) - 65).mb_chr(0x1F1E6 + ord($region[1]) - 65);
    }

    /**
     * Why a phone number looks wrong, in plain words for the customer, or null when it
     * looks fine. Directors (24 Nov 2026): a website booking came in with 0789456123
     * (a digit short) and couldn't be reached; ETO stopped the customer to recheck.
     * Customer forms BLOCK on this; admin forms only warn (the office may know better).
     * Mirrored in public/js/cet-phone-check.js for the instant check in the browser.
     */
    public static function problem(?string $number): ?string
    {
        $raw = trim((string) $number);
        if ($raw === '') {
            return null;
        }
        // A pasted "Tel: +33 6 …" is read as the number inside it.
        $clean = self::cleanPaste($raw);
        if ($clean !== $raw && preg_match('/\d{7}/', preg_replace('/\D/', '', $clean))) {
            $raw = $clean;
        }
        if (preg_match('/[a-z]/i', $raw)) {
            return 'Please enter numbers only in the phone number.';
        }
        $d = preg_replace('/\D/', '', $raw);
        $intl = str_starts_with($raw, '+') || str_starts_with($d, '00');
        if ($intl) {
            $d = str_starts_with($raw, '+') ? $d : substr($d, 2);
            if (str_starts_with($d, '44')) {
                return self::ukProblem('0'.ltrim(substr($d, 2), '0'));
            }

            return strlen($d) < 8 || strlen($d) > 15
                ? 'This international number doesn\'t look complete. Please check it, including the country code.'
                : null;
        }
        if (str_starts_with($d, '44') && strlen($d) >= 11) {
            return self::ukProblem('0'.ltrim(substr($d, 2), '0'));
        }
        // Written the American way, or 11+ digits with no leading 0: it carries its
        // own country code (12162009800, 33664200656), so it isn't a UK number.
        if (self::looksNorthAmerican($raw)) {
            return null;
        }
        if (! str_starts_with($d, '0') && strlen($d) >= 11) {
            return strlen($d) > 15
                ? 'This international number doesn\'t look complete. Please check it, including the country code.'
                : null;
        }
        if (! str_starts_with($d, '0')) {
            // Ten bare digits: fine when it's a US/Canada number without its +1
            // (2125550123); otherwise it's not a UK number (they have eleven, with a 0).
            if (strlen($d) === 10) {
                if (self::wa($d) !== null) {
                    return null; // can only be a US/Canada number: read as +1
                }

                return preg_match(self::UK_WITHOUT_ZERO, $d)
                    ? 'This number is missing its start. If it\'s a UK number, add the 0 (0'.substr($d, 0, 4).'…). If it\'s from the US or Canada, add +1. For anywhere else, start with + and the country code.'
                    : 'This number has 10 digits. UK numbers have 11 and start with 0, for example 07700 900123. For a number abroad, start with + and the country code.';
            }

            return 'Please check your phone number. UK numbers start with 0, for example 07700 900123. For a number abroad, start with + and the country code.';
        }

        return self::ukProblem($d);
    }

    private static function ukProblem(string $n): ?string
    {
        $len = strlen($n);
        $mobile = str_starts_with($n, '07');
        if ($len < ($mobile ? 11 : 10)) {
            return $mobile
                ? 'This mobile number looks too short. UK mobiles have 11 digits, for example 07700 900123. Please check it.'
                : 'This phone number looks too short. UK numbers have 10 or 11 digits. Please check it.';
        }
        if ($len > 11) {
            return 'This phone number looks too long. UK numbers have 11 digits, for example 07700 900123. Please check it.';
        }
        // Only some 01 areas (not 011x / 01x1 cities) and 0800 have 10-digit numbers;
        // a 10-digit 020, 0114, 0121, 03 or 08 number has lost a digit.
        if ($len === 10 && ! preg_match('/^0(1[2-9][02-9]|800)/', $n)) {
            return 'This phone number looks too short. UK numbers have 11 digits, for example 0114 399 8242. Please check it.';
        }
        // UK numbers start 01, 02, 03, 055/056, 07, 08 or 09 — 04 and 06 don't exist,
        // and an Irish 08x mobile typed without +353 lands here too.
        if (! preg_match('/^0(1[1-9]|2[03489]|3[0347]|5[56]|7|8[0247]|9[018])/', $n)) {
            return 'This doesn\'t look like a UK number. If it\'s from abroad, start with + and the country code.';
        }
        if (preg_match('/^0(\d)\1{8,}$/', $n)) {
            return 'This phone number doesn\'t look real. Please check it.';
        }

        return null;
    }

    /**
     * Normalise what the office typed into the international format ETO used
     * ("+447700900123", "+13478820640"), using the country picked beside the box.
     *
     *  - "+…" or "00…" already says its country — kept, just tidied.
     *  - Otherwise the number is read in the picked country (default UK): its
     *    national trunk 0 is dropped and the dialling code added, so a US
     *    "347 882 0640" picked as United States becomes +13478820640 instead of
     *    being mistaken for a UK number.
     *
     * Anything too short to be a number is returned trimmed, untouched.
     */
    public static function normalise(?string $number, ?string $region = 'GB'): ?string
    {
        $raw = self::cleanPaste($number);
        if ($raw === '') {
            return null;
        }
        $digits = preg_replace('/\D/', '', $raw);
        if (strlen($digits) < 7) {
            return $raw;
        }

        // Already international.
        if (str_starts_with($raw, '+') || str_starts_with($digits, '00')) {
            $wa = self::wa(str_starts_with($raw, '+') ? '00'.$digits : $digits);

            return $wa ? '+'.$wa : $raw;
        }

        $region = strtoupper((string) $region) ?: 'GB';
        $code = self::COUNTRIES[$region][1] ?? '44';

        // Written the American way ("216-200-9800", "(216) 200-9800") with the picker
        // left on the UK default: that's a US/Canada number, never +44 216… (7 Dec
        // 2026, Forged Solutions' Cleveland office saved as +442162009800).
        if ($code === '44' && self::looksNorthAmerican($raw)) {
            return '+1'.substr($digits, -10);
        }

        if ($code === '44') {
            $wa = self::wa($digits);

            return $wa ? '+'.$wa : $raw;
        }

        // Typed WITH the country code but no "+" (e.g. 353860889895 picked as Ireland).
        if (str_starts_with($digits, $code) && strlen($digits) - strlen($code) >= 8) {
            return '+'.$digits;
        }
        // Italy keeps its leading 0; everywhere else drops the national trunk 0.
        if ($region !== 'IT') {
            $digits = ltrim($digits, '0');
        }

        return '+'.$code.$digits;
    }

    /**
     * A number typed in the North American 3-3-4 pattern: "216-200-9800",
     * "(216) 200-9800", "216.200.9800", optionally with a leading "1". UK numbers
     * are never written like this (they start 0, or 7 for a mobile, in 4/5-6 groups).
     */
    /**
     * The number out of whatever was pasted ("Tel: +33 6 64 20 06 56", "Mob 07700
     * 900123 (work)"): the first run that looks like a phone number, else the text
     * as typed. ETO read pasted numbers like this (directors, 7 Dec 2026).
     */
    public static function cleanPaste(?string $raw): string
    {
        $raw = trim((string) $raw);
        if (preg_match('/\+?\(?\d[\d\s().\-]{5,}\d/', $raw, $m)) {
            return trim($m[0]);
        }

        return $raw;
    }

    public static function looksNorthAmerican(?string $raw): bool
    {
        return (bool) preg_match('/^\s*(?:\+?1[\s.\-]?)?\(?[2-9]\d{2}\)?[\s.\-]\s*[2-9]\d{2}[\s.\-]\d{4}\s*$/', (string) $raw);
    }

    /**
     * The picker's country for a stored number (+1… is shown as United States).
     * UK when blank or unrecognised.
     */
    public static function pickerRegion(?string $number): string
    {
        $region = trim((string) $number) === '' ? null : self::region($number);

        return $region && isset(self::COUNTRIES[$region]) ? $region : 'GB';
    }

    /**
     * The same number in the formats it may already be stored in, for matching an
     * existing customer (old records hold "07700 900123", ETO ones "+447700900123").
     *
     * @return list<string>
     */
    public static function variants(?string $number): array
    {
        $raw = trim((string) $number);
        if ($raw === '') {
            return [];
        }
        $out = [$raw];
        if ($wa = self::wa($raw)) {
            $out[] = '+'.$wa;
            $out[] = $wa;
            if (str_starts_with($wa, '44')) {
                $national = '0'.substr($wa, 2);
                $out[] = $national;
                if (strlen($national) === 11) {
                    $out[] = substr($national, 0, 5).' '.substr($national, 5);
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * The dialling code and the rest of the number, from international digits
     * (e.g. 353860889895 → ['353', '860889895']). Null when not usable.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function split(?string $number): ?array
    {
        $d = self::wa($number);
        if ($d === null) {
            return null;
        }
        foreach (self::allCodes() as $code => $_region) {
            $code = (string) $code; // PHP casts numeric array keys to int — keep it a string
            if (str_starts_with($d, $code)) {
                return [$code, substr($d, strlen($code))];
            }
        }

        return null;
    }

    /**
     * The ISO region the number belongs to (GB, IE, …), recognised from its
     * dialling code, or null if we can't tell. UK numbers in national form
     * (07…) are treated as GB, since that's this system's home region.
     */
    public static function region(?string $number): ?string
    {
        $split = self::split($number);
        if ($split === null) {
            return null;
        }
        // +1 is shared by the US and Canada: the area code tells them apart.
        if ($split[0] === '1' && strlen($split[1]) === 10) {
            $area = substr($split[1], 0, 3);

            return self::NANP_OTHER[$area][0] ?? PhoneAreaCodes::NANP[$area][1] ?? 'US';
        }

        return self::allCodes()[$split[0]] ?? null;
    }

    /**
     * Where a number is from, for showing beside it the way a phone does:
     * "Connecticut, United States" for +1 203…, "Ontario, Canada" for +1 416…,
     * "Ireland" for +353…. Null for UK numbers (home, nothing to say) and for
     * numbers we can't place.
     */
    public static function location(?string $number): ?string
    {
        $split = self::split($number);
        if ($split === null || $split[0] === '44') {
            return null;
        }
        $region = self::region($number);
        $country = self::countryName($region);

        if ($split[0] === '1' && strlen($split[1]) === 10 && ! isset(self::NANP_OTHER[substr($split[1], 0, 3)])
            && ($place = PhoneAreaCodes::NANP[substr($split[1], 0, 3)][0] ?? null)) {
            return $place.($country ? ', '.$country : '');
        }

        return $country;
    }

    /**
     * The number in E.164 form for dialling (tel: links): "+447700900123",
     * "+353860889895". Null when there aren't enough digits. Works for any
     * country, so an international customer's number dials correctly.
     */
    public static function e164(?string $number): ?string
    {
        $d = self::wa($number);

        return $d === null ? null : '+'.$d;
    }

    /**
     * E.164 for DIALLING a number that's already on file (masked line, Twilio,
     * WhatsApp resend). Same as e164(), except a bare ten-digit 7… number saved
     * before 16 Dec 2026 is still read as a UK mobile missing its 0, exactly as the
     * live system always dialled it, so existing drivers' and customers' calls keep
     * connecting. New numbers typed in are never guessed this way (see wa()).
     */
    public static function storedE164(?string $number): ?string
    {
        if ($e164 = self::e164($number)) {
            return $e164;
        }
        $d = preg_replace('/\D/', '', (string) $number);
        $bare = ! str_contains(substr(trim((string) $number), 0, strcspn(trim((string) $number), '0123456789')), '+');

        return $bare && strlen($d) === 10 && $d[0] === '7' ? '+44'.$d : null;
    }

    /**
     * A human-readable number for showing on screen / invoices — recognised to its
     * country and grouped so it reads cleanly, e.g. "07700 900123" for UK,
     * "+353 860 889 895" for Ireland. Falls back to the trimmed input when we can't
     * parse it, so nothing is ever blanked.
     */
    public static function display(?string $number): ?string
    {
        $raw = trim((string) $number);
        // Two numbers or an extension in one field ("07700 900123 / 07700 900124",
        // "… x123"): laying it out would run every digit together, so show it as typed.
        $extra = preg_replace('/\D/', '', $raw) !== preg_replace('/\D/', '', self::cleanPaste($raw));
        $split = $extra ? null : self::split($number);
        if ($split === null) {
            return $raw === '' ? null : $raw;
        }

        [$code, $rest] = $split;

        // UK: the familiar national form, grouped the way BT/Ofcom write it.
        if ($code === '44') {
            return self::ukDisplay('0'.$rest);
        }

        // US / Canada, written the North American way: +1 (203) 274-0294.
        if ($code === '1' && strlen($rest) === 10) {
            return '+1 ('.substr($rest, 0, 3).') '.substr($rest, 3, 3).'-'.substr($rest, 6);
        }

        // Ireland: +353 86 088 9895 (mobiles 08x), Dublin +353 1 234 5678.
        if ($code === '353' && strlen($rest) === 9 && $rest[0] === '8') {
            return '+353 '.substr($rest, 0, 2).' '.substr($rest, 2, 3).' '.substr($rest, 5);
        }
        if ($code === '353' && strlen($rest) === 8 && $rest[0] === '1') {
            return '+353 1 '.substr($rest, 1, 3).' '.substr($rest, 4);
        }

        // Belgium mobiles (04xx): +32 470 12 34 56.
        if ($code === '32' && strlen($rest) === 9 && $rest[0] === '4') {
            return '+32 '.substr($rest, 0, 3).' '.trim(chunk_split(substr($rest, 3), 2, ' '));
        }

        // France / Belgium: +33 6 12 34 56 78.
        if (in_array($code, ['33', '32'], true) && strlen($rest) === 9) {
            return '+'.$code.' '.$rest[0].' '.trim(chunk_split(substr($rest, 1), 2, ' '));
        }

        // Spain: +34 612 34 56 78.
        if ($code === '34' && strlen($rest) === 9) {
            return '+34 '.substr($rest, 0, 3).' '.trim(chunk_split(substr($rest, 3), 2, ' '));
        }

        // Netherlands mobiles: +31 6 1234 5678.
        if ($code === '31' && strlen($rest) === 9 && $rest[0] === '6') {
            return '+31 6 '.substr($rest, 1, 4).' '.substr($rest, 5);
        }

        // Germany mobiles (15x/16x/17x): +49 151 23456789.
        if ($code === '49' && preg_match('/^1[5-7]\d/', $rest)) {
            return '+49 '.substr($rest, 0, 3).' '.substr($rest, 3);
        }

        // Everyone else: "+<code> " then the rest in readable groups, never ending
        // on a lone digit (+92 300 123 4567, +974 3312 3456, +86 138 0013 8000).
        $groups = match (strlen($rest)) {
            7 => [3, 4], 8 => [4, 4], 9 => [3, 3, 3], 10 => [3, 3, 4], 11 => [3, 4, 4], 12 => [4, 4, 4],
            default => null,
        };
        if ($groups === null) {
            return '+'.$code.' '.trim(chunk_split($rest, 3, ' '));
        }
        $parts = [];
        $at = 0;
        foreach ($groups as $len) {
            $parts[] = substr($rest, $at, $len);
            $at += $len;
        }

        return '+'.$code.' '.implode(' ', $parts);
    }

    /**
     * A UK national number grouped by its type: 07700 900123 (mobile),
     * 020 7946 0018 (London and the other 02x cities), 0114 399 8242 (the
     * 011x / 01x1 cities), 0300 123 4567 (03/08/09), 01226 123456 (other areas).
     */
    private static function ukDisplay(string $n): string
    {
        // The few 10-digit UK numbers: 0800 123456, 01204 12345, 016977 3456.
        if (strlen($n) === 10) {
            return match (true) {
                str_starts_with($n, '0800') => substr($n, 0, 4).' '.substr($n, 4),
                str_starts_with($n, '016977') => substr($n, 0, 6).' '.substr($n, 6),
                str_starts_with($n, '01') => substr($n, 0, 5).' '.substr($n, 5),
                default => $n,
            };
        }
        if (strlen($n) !== 11) {
            return $n;
        }
        if (str_starts_with($n, '07')) {
            return substr($n, 0, 5).' '.substr($n, 5);
        }
        if (str_starts_with($n, '02')) {
            return substr($n, 0, 3).' '.substr($n, 3, 4).' '.substr($n, 7);
        }
        if (preg_match('/^(011\d|01\d1)/', $n) || preg_match('/^0[389]/', $n)) {
            return substr($n, 0, 4).' '.substr($n, 4, 3).' '.substr($n, 7);
        }
        if (str_starts_with($n, '01')) {
            return substr($n, 0, 5).' '.substr($n, 5);
        }

        return $n;
    }
}

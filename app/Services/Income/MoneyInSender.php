<?php

namespace App\Services\Income;

/**
 * Who a bank credit is from, as far as its description says: the words left
 * once references, banks and payment jargon are taken out ("NIP/OPAY/ADA
 * OKAFOR/TRF 0012" → "ada okafor"). Only an exact match counts as the same
 * sender, so an answer is never applied to someone else's money.
 */
class MoneyInSender
{
    /** Words every transfer has: on their own they name nobody. */
    private const NOISE = [
        // Payment jargon
        'nip', 'neft', 'rtgs', 'trf', 'trsf', 'tfr', 'transfer', 'transfers', 'xfer', 'inward', 'inflow', 'credit', 'credited', 'deposit',
        'payment', 'pymt', 'pmt', 'received', 'receive', 'money', 'funds', 'fund', 'cash', 'mobile', 'app', 'web', 'ussd', 'pos', 'atm',
        'online', 'internet', 'banking', 'instant', 'electronic', 'interac', 'etransfer', 'zelle', 'ach', 'wire', 'direct', 'ref', 'reference',
        'session', 'txn', 'transaction', 'narration', 'remark', 'account', 'acct', 'wallet', 'topup',
        'from', 'frm', 'for', 'via', 'the', 'and', 'with', 'your',
        // Months, which change on every payment
        'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'sept', 'oct', 'nov', 'dec',
        'january', 'february', 'march', 'april', 'june', 'july', 'august', 'september', 'october', 'november', 'december',
        // Banks and wallets the money came through
        'bank', 'microfinance', 'mfb', 'plc', 'gtb', 'gtbank', 'guaranty', 'trust', 'access', 'zenith', 'uba', 'united', 'africa', 'first', 'firstbank',
        'fbn', 'fidelity', 'fcmb', 'sterling', 'union', 'unity', 'wema', 'alat', 'stanbic', 'ibtc', 'polaris', 'keystone', 'ecobank', 'heritage',
        'providus', 'jaiz', 'opay', 'palmpay', 'kuda', 'moniepoint', 'vfd', 'paycom', 'paystack', 'flutterwave', 'paypal', 'wise',
    ];

    private const MIN_WORD_LENGTH = 3;

    /** Null when the description doesn't say who it's from. */
    public static function key(string $description): ?string
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($description), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn (string $word) => mb_strlen($word) >= self::MIN_WORD_LENGTH && ! in_array($word, self::NOISE, true));

        return $words === [] ? null : mb_substr(implode(' ', $words), 0, 191);
    }
}

/**
 * Feeder Reseller — local rules-based customer message extraction.
 * Browser + Node compatible. No network calls.
 */
(function (root, factory) {
    'use strict';

    var api = factory();
    if (root) {
        root.FeederCustomerMessageExtract = api;
    }
}(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';

    var FIELD_BOUNDARY =
        '(?=\\s*(?:(?:' +
        'name|customer\\s*name|full\\s*name|nama|mage\\s*nama|customer\\s*ge\\s*nama|' +
        'phone|mobile|contact|telephone|whatsapp|tp|දුරකථන|ජංගම|' +
        'address|delivery\\s*address|shipping\\s*address|ලිපිනය|address\\s*eka|delivery\\s*address\\s*eka|' +
        'city|district|ප්‍රදේශය|නගරය|qty|quantity|ප්‍රමාණය|item|product|order' +
        ')\\s*[:\\-]|$))';

    function normalizeWhitespace(value) {
        return String(value || '')
            .replace(/\r\n/g, '\n')
            .replace(/\r/g, '\n')
            .replace(/[ \t]+/g, ' ')
            .trim();
    }

    function collapseInternalSpace(value) {
        return String(value || '').replace(/[ \t]+/g, ' ').trim();
    }

    function digitsOnly(value) {
        return String(value || '').replace(/\D/g, '');
    }

    /**
     * Normalize confident Sri Lankan mobile numbers to local 0XXXXXXXXX form.
     * Returns null when the digit sequence is not a clear SL mobile.
     */
    function normalizeSriLankanMobile(raw) {
        var digits = digitsOnly(raw);

        if (/^94[7]\d{8}$/.test(digits)) {
            return '0' + digits.slice(2);
        }

        if (/^0[7]\d{8}$/.test(digits)) {
            return digits;
        }

        if (/^7\d{8}$/.test(digits)) {
            return '0' + digits;
        }

        return null;
    }

    function isLikelyPhoneCandidate(raw) {
        return normalizeSriLankanMobile(raw) !== null;
    }

    function uniquePhones(phones) {
        var seen = {};
        var result = [];

        phones.forEach(function (phone) {
            var normalized = normalizeSriLankanMobile(phone);
            if (!normalized || seen[normalized]) {
                return;
            }
            seen[normalized] = true;
            result.push(normalized);
        });

        return result;
    }

    function labelledValue(text, labelPattern) {
        var source = String(text || '');
        var pattern = new RegExp(
            '(?:^|[\\n;,|])\\s*(?:' + labelPattern + ')\\s*[:\\-–]\\s*(.+?)' + FIELD_BOUNDARY,
            'i'
        );
        var match = source.match(pattern);
        if (!match) {
            return null;
        }

        var value = collapseInternalSpace(match[1].replace(/\n+/g, ' '));
        return value || null;
    }

    function labelledMultilineValue(text, labelPattern) {
        var source = String(text || '');
        var pattern = new RegExp(
            '(?:^|[\\n;,|])\\s*(?:' + labelPattern + ')\\s*[:\\-–]\\s*([\\s\\S]+?)' + FIELD_BOUNDARY,
            'i'
        );
        var match = source.match(pattern);
        if (!match) {
            return null;
        }

        var value = normalizeWhitespace(match[1]);
        return value || null;
    }

    function looksLikeName(value) {
        var name = collapseInternalSpace(value);
        if (!name || name.length < 2 || name.length > 80) {
            return false;
        }

        if (isLikelyPhoneCandidate(name)) {
            return false;
        }

        if (/https?:\/\//i.test(name) || /@/.test(name)) {
            return false;
        }

        // Reject pure numbers / codes.
        if (/^[\d\s\-+]+$/.test(name)) {
            return false;
        }

        // Reject sentences that are clearly not names.
        if (/\b(address|phone|order|qty|quantity|deliver|ගමන්|ලිපිනය)\b/i.test(name)) {
            return false;
        }

        // Allow Latin, Sinhala, and common name punctuation.
        if (!/^[\p{L}\p{M} .'\-]+$/u.test(name)) {
            return false;
        }

        var words = name.split(/\s+/).filter(Boolean);
        if (words.length > 6) {
            return false;
        }

        return true;
    }

    function extractPhoneNumbers(text) {
        var source = String(text || '');
        var labelled = [];
        var unlabelled = [];

        var labelledPattern = new RegExp(
            '(?:^|[\\n;,|])\\s*(?:phone|mobile|contact|telephone|whatsapp|\\btp\\b|' +
                'phone\\s*number|mobile\\s*number|contact\\s*number|' +
                'දුරකථන|ජංගම|phone\\s*eka|mobile\\s*eka|number\\s*eka|tp\\s*eka)' +
                '\\s*[:\\-–]?\\s*(\\+?\\d[\\d \\t\\-]{8,18}\\d)',
            'gi'
        );

        var labelledMatch;
        while ((labelledMatch = labelledPattern.exec(source)) !== null) {
            if (isLikelyPhoneCandidate(labelledMatch[1])) {
                labelled.push(labelledMatch[1]);
            }
        }

        // Local 07XXXXXXXX / 7XXXXXXXX, or international 94 7XXXXXXXX, with optional spaces/hyphens.
        var loosePattern = /(?:^|[^\d])((?:\+?94[\s\-]?|0)?7(?:[\s\-]?\d){8})(?!\d)/g;
        var looseMatch;
        while ((looseMatch = loosePattern.exec(source)) !== null) {
            if (isLikelyPhoneCandidate(looseMatch[1])) {
                unlabelled.push(looseMatch[1]);
            }
        }

        var preferred = uniquePhones(labelled);
        var fallback = uniquePhones(unlabelled);

        fallback.forEach(function (phone) {
            if (preferred.indexOf(phone) === -1) {
                preferred.push(phone);
            }
        });

        return preferred;
    }

    function extractCustomerName(text) {
        var source = String(text || '');

        var labelledName = labelledValue(
            source,
            'name|customer\\s*name|full\\s*name|nama|mage\\s*nama|customer\\s*ge\\s*nama|නම'
        );

        if (labelledName && looksLikeName(labelledName)) {
            return labelledName;
        }

        var naturalPatterns = [
            /\bmy\s+name\s+is\s+([A-Za-z][A-Za-z .'\-]{1,60})/i,
            /\bi\s+am\s+([A-Za-z][A-Za-z .'\-]{1,60})/i,
            /\bthis\s+is\s+([A-Za-z][A-Za-z .'\-]{1,60})/i,
            /\bmage\s+nama\s+([A-Za-z\u0D80-\u0DFF][\w\u0D80-\u0DFF .'\-]{1,60})/i,
            /\bmage\s+name\s+([A-Za-z\u0D80-\u0DFF][\w\u0D80-\u0DFF .'\-]{1,60})/i,
            /\bnama\s+([A-Za-z\u0D80-\u0DFF][\w\u0D80-\u0DFF .'\-]{1,60})/i,
            /මගේ\s*නම\s*[:\-–]?\s*([A-Za-z\u0D80-\u0DFF][\w\u0D80-\u0DFF .'\-]{1,60})/i,
        ];

        for (var i = 0; i < naturalPatterns.length; i += 1) {
            var match = source.match(naturalPatterns[i]);
            if (!match) {
                continue;
            }

            var candidate = collapseInternalSpace(match[1])
                .split(/[.,!?;:\n]/)[0]
                .trim()
                .replace(/[.,;:]+$/, '');
            if (looksLikeName(candidate)) {
                return candidate;
            }
        }

        return null;
    }

    function trimAddressCandidate(value) {
        var candidate = normalizeWhitespace(value);
        candidate = candidate.split(
            /\b(?:phone|mobile|contact|telephone|whatsapp|tp|call\s+me|qty|quantity)\b/i
        )[0];
        candidate = candidate.replace(/[.;]+$/g, '').trim();
        return candidate;
    }

    function extractAddress(text) {
        var source = String(text || '');

        var labelled = labelledMultilineValue(
            source,
            'address|delivery\\s*address|shipping\\s*address|ලිපිනය|address\\s*eka|delivery\\s*address\\s*eka|ship\\s*to'
        );

        if (labelled && labelled.length >= 3 && !isLikelyPhoneCandidate(labelled)) {
            return labelled;
        }

        var naturalPatterns = [
            /\b(?:deliver(?:y)?\s+to|send\s+to|shipping\s+to)\s*[:\-–]?\s*([^\n]{5,200})/i,
            /\b(?:address\s+is|my\s+address\s+is)\s*[:\-–]?\s*([^\n]{5,200})/i,
            /ලිපිනය\s*[:\-–]?\s*([^\n]{3,200})/i,
            /\b(?:address\s*eka|delivery\s*address\s*eka)\s*[:\-–]?\s*([^\n]{5,200})/i,
        ];

        for (var i = 0; i < naturalPatterns.length; i += 1) {
            var match = source.match(naturalPatterns[i]);
            if (!match) {
                continue;
            }

            var candidate = trimAddressCandidate(match[1]);
            if (candidate.length >= 3 && !isLikelyPhoneCandidate(candidate)) {
                return candidate;
            }
        }

        return null;
    }

    function extractCity(text) {
        var labelled = labelledValue(text, 'city|නගරය|city\\s*eka');
        if (!labelled || isLikelyPhoneCandidate(labelled) || labelled.length > 60) {
            return null;
        }

        return labelled.replace(/[.,;]+$/, '');
    }

    function extractDistrict(text) {
        var labelled = labelledValue(text, 'district|ප්‍රදේශය|district\\s*eka');
        if (!labelled || isLikelyPhoneCandidate(labelled) || labelled.length > 60) {
            return null;
        }

        return labelled.replace(/[.,;]+$/, '');
    }

    function extractQuantity(text) {
        var source = String(text || '');

        var labelled = labelledValue(source, 'qty|quantity|ප්‍රමාණය|qty\\s*eka|quantity\\s*eka');
        if (labelled) {
            var labelledDigits = labelled.match(/\b([1-9]\d{0,3})\b/);
            if (labelledDigits) {
                var labelledQty = Number(labelledDigits[1]);
                if (labelledQty >= 1 && labelledQty <= 9999) {
                    return labelledQty;
                }
            }
        }

        var natural = source.match(/\b(?:qty|quantity)\s*(?:is|=|:)?\s*([1-9]\d{0,3})\b/i);
        if (natural) {
            var qty = Number(natural[1]);
            if (qty >= 1 && qty <= 9999) {
                return qty;
            }
        }

        var xPattern = source.match(/\b(?:x|×)\s*([1-9]\d{0,3})\b/i);
        if (xPattern) {
            var xQty = Number(xPattern[1]);
            if (xQty >= 1 && xQty <= 9999) {
                return xQty;
            }
        }

        return null;
    }

    /**
     * @returns {{
     *   customerName: ?string,
     *   primaryPhone: ?string,
     *   secondaryPhone: ?string,
     *   address: ?string,
     *   city: ?string,
     *   district: ?string,
     *   quantity: ?number,
     *   populatedFields: string[],
     *   needsReviewFields: string[]
     * }}
     */
    function extractCustomerDetails(text) {
        var phones = extractPhoneNumbers(text);
        var customerName = extractCustomerName(text);
        var address = extractAddress(text);
        var city = extractCity(text);
        var district = extractDistrict(text);
        var quantity = extractQuantity(text);

        var populatedFields = [];
        var needsReviewFields = [];

        if (customerName) {
            populatedFields.push('customer_name');
        } else {
            needsReviewFields.push('customer_name');
        }

        if (phones[0]) {
            populatedFields.push('primary_phone');
        } else {
            needsReviewFields.push('primary_phone');
        }

        if (phones[1]) {
            populatedFields.push('secondary_phone');
        }

        if (address) {
            populatedFields.push('address_line1');
        } else {
            needsReviewFields.push('address_line1');
        }

        if (city) {
            populatedFields.push('city_name');
        }

        if (district) {
            populatedFields.push('district_name');
        }

        if (quantity !== null) {
            populatedFields.push('quantity');
        }

        return {
            customerName: customerName,
            primaryPhone: phones[0] || null,
            secondaryPhone: phones[1] || null,
            address: address,
            city: city,
            district: district,
            quantity: quantity,
            populatedFields: populatedFields,
            needsReviewFields: needsReviewFields,
        };
    }

    return {
        extractPhoneNumbers: extractPhoneNumbers,
        extractCustomerName: extractCustomerName,
        extractAddress: extractAddress,
        extractCity: extractCity,
        extractDistrict: extractDistrict,
        extractQuantity: extractQuantity,
        extractCustomerDetails: extractCustomerDetails,
        normalizeSriLankanMobile: normalizeSriLankanMobile,
    };
}));

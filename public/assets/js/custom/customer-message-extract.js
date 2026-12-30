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

    var NAME_LABELS =
        'customer\\s*name|full\\s*name|ගනුදෙනුකරුගේ\\s*නම|mage\\s*nama|customer\\s*ge\\s*nama|name|nama|නම';
    var ADDRESS_LABELS =
        'delivery\\s*address\\s*eka|delivery\\s*address|shipping\\s*address|බෙදාහැරීමේ\\s*ලිපිනය|' +
        'address\\s*eka|ship\\s*to|address|ලිපිනය|lipinaya';
    var PHONE_LABELS =
        'phone\\s*number|mobile\\s*number|contact\\s*number|call\\s*number|දුරකථන\\s*අංකය|' +
        'phone\\s*eka|mobile\\s*eka|number\\s*eka|num\\s*eka|tp\\s*eka|whatsapp|telephone|' +
        'contact|mobile|phone|tel|දුරකථනය|දුරකථන|ජංගම|\\btp\\b';
    var CITY_LABELS = 'city\\s*eka|town|city|නගරය';
    var DISTRICT_LABELS = 'district\\s*eka|district|දිස්ත්‍රික්කය|ප්‍රදේශය';
    var QTY_LABELS = 'quantity\\s*eka|qty\\s*eka|quantity|ප්‍රමාණය|qty';

    var FIELD_BOUNDARY =
        '(?=\\s*(?:(?:' +
        NAME_LABELS + '|' + PHONE_LABELS + '|' + ADDRESS_LABELS + '|' +
        CITY_LABELS + '|' + DISTRICT_LABELS + '|' + QTY_LABELS + '|' +
        'item|product|order' +
        ')\\s*[:\\-–]|$))';

    var MOBILE_PREFIX = '7(?:0|1|2|4|5|6|7|8)';
    var LANDLINE_AREA =
        '(?:11|21|23|24|25|26|27|31|32|33|34|35|36|37|38|41|45|47|51|52|54|55|57|63|65|66|67|81|91)';
    var PHONE_SEP = '[\\s().\\-]*';
    var PHONE_AT_START = new RegExp(
        '^(?:' +
            '(?:(?:\\+|00)\\s*94|' +
            '94)' + PHONE_SEP + '0?' + PHONE_SEP +
            '(?:' + MOBILE_PREFIX + '|' + LANDLINE_AREA + ')' +
            '|' +
            '\\(?0\\)?' + PHONE_SEP +
            '(?:' + MOBILE_PREFIX + '|' + LANDLINE_AREA + ')' +
            '|' +
            MOBILE_PREFIX +
        ')' +
        '(?:' + PHONE_SEP + '\\d){7}'
    );

    var ROAD_SUFFIX =
        /^\s*(?:road|rd|street|st|lane|ln|avenue|ave|mawatha|mw|drive|පාර|මාවත|පටුමග)\b/i;

    var ADDRESS_HINT =
        /\d|[,/]|(\b(?:no|road|rd|street|st|lane|avenue|mw|mawatha|near|close|house)\b)|පාර|මාවත|අංක|පටුමග/i;

    var CONVERSATIONAL_LINE =
        /^(?:hi|hello|hey|please|thanks|thank you|order|deliver(?:y)?|call me|ආයුබෝවන්)\b/i;

    var locationIndex = null;

    function locationsCatalog() {
        return (typeof globalThis !== 'undefined' && globalThis.FeederCustomerMessageLocations) || null;
    }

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

    function isLetterOrMark(ch) {
        return !!ch && /[\p{L}\p{M}]/u.test(ch);
    }

    function isAssignedMobileNsn(nsn) {
        return /^7(?:0|1|2|4|5|6|7|8)\d{7}$/.test(nsn);
    }

    function isAssignedLandlineNsn(nsn) {
        return /^(?:11|21|23|24|25|26|27|31|32|33|34|35|36|37|38|41|45|47|51|52|54|55|57|63|65|66|67|81|91)\d{7}$/.test(nsn);
    }

    /**
     * Normalize confident Sri Lankan mobile or landline numbers to local 0XXXXXXXXX form.
     * Returns null when the digit sequence is not a clear SL contact number.
     */
    function normalizeSriLankanPhone(raw) {
        var digits = digitsOnly(raw);
        if (!digits) {
            return null;
        }

        if (digits.indexOf('0094') === 0) {
            digits = digits.slice(2);
        }

        if (digits.indexOf('94') === 0 && digits.length === 11) {
            digits = '0' + digits.slice(2);
        }

        if (digits.length === 9 && (isAssignedMobileNsn(digits) || isAssignedLandlineNsn(digits))) {
            digits = '0' + digits;
        }

        if (digits.length !== 10 || digits.charAt(0) !== '0') {
            return null;
        }

        var nsn = digits.slice(1);
        if (isAssignedMobileNsn(nsn) || isAssignedLandlineNsn(nsn)) {
            return digits;
        }

        return null;
    }

    /**
     * Normalize confident Sri Lankan mobile numbers to local 0XXXXXXXXX form.
     * Kept for existing callers; landlines are handled by normalizeSriLankanPhone.
     */
    function normalizeSriLankanMobile(raw) {
        var normalized = normalizeSriLankanPhone(raw);
        if (!normalized) {
            return null;
        }

        return isAssignedMobileNsn(normalized.slice(1)) ? normalized : null;
    }

    function isLikelyPhoneCandidate(raw) {
        return normalizeSriLankanPhone(raw) !== null;
    }

    function uniquePhones(phones) {
        var seen = {};
        var result = [];

        phones.forEach(function (phone) {
            var normalized = normalizeSriLankanPhone(phone);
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
            '(?:^|[\\n;,|])\\s*(?:' + labelPattern + ')\\s*(?:[:\\-–]\\s*|\\s+)(.+?)' + FIELD_BOUNDARY,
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
            '(?:^|[\\n;,|])\\s*(?:' + labelPattern + ')\\s*(?:[:\\-–]\\s*|\\s+)([\\s\\S]+?)' + FIELD_BOUNDARY,
            'i'
        );
        var match = source.match(pattern);
        if (!match) {
            return null;
        }

        var value = normalizeWhitespace(match[1]);
        return value || null;
    }

    function stripKnownLabel(value, labelPattern) {
        var pattern = new RegExp('^(?:' + labelPattern + ')\\s*[:\\-–]?\\s*', 'i');
        return collapseInternalSpace(String(value || '').replace(pattern, ''));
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

        if (/^[\d\s\-+]+$/.test(name)) {
            return false;
        }

        if (/\b(address|phone|order|qty|quantity|deliver|please|thanks|thank|hello|want|buy|product|today|ගමන්|ලිපිනය|lipinaya|num eka|phone eka)\b/i.test(name)) {
            return false;
        }

        if (/^(?:hi|hey|call me)\b/i.test(name)) {
            return false;
        }

        if (/^(?:and|or|the|to|for|on|at|of|in|is|my|a|an|with|from|call)$/i.test(name)) {
            return false;
        }

        if (/^(?:mage\s+nama|nama|name|නම|address\s*eka|lipinaya)\b/i.test(name)) {
            return false;
        }

        if (!/^[\p{L}\p{M} .'\-]+$/u.test(name)) {
            return false;
        }

        var words = name.split(/\s+/).filter(Boolean);
        if (words.length > 6) {
            return false;
        }

        return true;
    }

    function looksLikeAddress(value) {
        var address = collapseInternalSpace(value);
        if (!address || address.length < 3 || isLikelyPhoneCandidate(address)) {
            return false;
        }

        if (/^[\d\s+\-().]+$/.test(address)) {
            return false;
        }

        if (ADDRESS_HINT.test(address)) {
            return true;
        }

        var location = matchLocation(address, {});
        return !!(location && (location.city || location.district));
    }

    function consumePhoneAt(source, start) {
        if (start > 0 && /\d/.test(source.charAt(start - 1))) {
            return null;
        }

        var slice = source.slice(start);
        var match = slice.match(PHONE_AT_START);
        if (!match) {
            return null;
        }

        var raw = match[0];
        var after = slice.charAt(raw.length);
        if (after && /\d/.test(after)) {
            return null;
        }

        var normalized = normalizeSriLankanPhone(raw);
        if (!normalized) {
            return null;
        }

        return {
            raw: raw,
            normalized: normalized,
            length: raw.length,
        };
    }

    function extractPhoneNumbers(text) {
        var source = String(text || '');
        var found = [];
        var seen = {};
        var i = 0;

        while (i < source.length) {
            var consumed = consumePhoneAt(source, i);
            if (consumed) {
                if (!seen[consumed.normalized]) {
                    seen[consumed.normalized] = true;
                    found.push(consumed.normalized);
                }
                i += consumed.length;
                continue;
            }
            i += 1;
        }

        return found;
    }

    function stripPhonesFromText(text) {
        var source = String(text || '');
        var output = '';
        var i = 0;

        while (i < source.length) {
            var consumed = consumePhoneAt(source, i);
            if (consumed) {
                output += ' ';
                i += consumed.length;
                continue;
            }
            output += source.charAt(i);
            i += 1;
        }

        return normalizeWhitespace(output.replace(/[ \t]+\n/g, '\n'));
    }

    function lineStartsWithLabel(line, labelPattern) {
        var pattern = new RegExp('^\\s*(?:' + labelPattern + ')\\s*(?:[:\\-–]\\s*|\\s+|$)', 'i');
        return pattern.test(line);
    }

    function valueAfterLabel(line, labelPattern) {
        var pattern = new RegExp('^\\s*(?:' + labelPattern + ')\\s*(?:[:\\-–]\\s*|\\s+)?(.*)$', 'i');
        var match = String(line || '').match(pattern);
        if (!match) {
            return '';
        }

        return collapseInternalSpace(match[1] || '');
    }

    function extractLabelledFromLines(text) {
        var lines = String(text || '').split('\n');
        var result = {
            name: null,
            address: null,
            city: null,
            district: null,
        };
        var addressLines = [];
        var collectingAddress = false;

        for (var i = 0; i < lines.length; i += 1) {
            var line = collapseInternalSpace(lines[i]);
            if (!line) {
                if (collectingAddress) {
                    collectingAddress = false;
                }
                continue;
            }

            if (lineStartsWithLabel(line, NAME_LABELS)) {
                collectingAddress = false;
                var nameValue = stripKnownLabel(valueAfterLabel(line, NAME_LABELS) || '', NAME_LABELS);
                if (!nameValue && i + 1 < lines.length && looksLikeName(lines[i + 1])) {
                    nameValue = collapseInternalSpace(lines[i + 1]);
                    i += 1;
                }
                if (nameValue && looksLikeName(nameValue)) {
                    result.name = nameValue;
                }
                continue;
            }

            if (lineStartsWithLabel(line, ADDRESS_LABELS)) {
                collectingAddress = true;
                addressLines = [];
                var firstAddress = valueAfterLabel(line, ADDRESS_LABELS);
                if (firstAddress) {
                    addressLines.push(firstAddress);
                }
                continue;
            }

            if (lineStartsWithLabel(line, CITY_LABELS)) {
                collectingAddress = false;
                result.city = valueAfterLabel(line, CITY_LABELS) || result.city;
                continue;
            }

            if (lineStartsWithLabel(line, DISTRICT_LABELS)) {
                collectingAddress = false;
                result.district = valueAfterLabel(line, DISTRICT_LABELS) || result.district;
                continue;
            }

            if (
                lineStartsWithLabel(line, PHONE_LABELS) ||
                lineStartsWithLabel(line, QTY_LABELS)
            ) {
                collectingAddress = false;
                continue;
            }

            if (collectingAddress) {
                addressLines.push(line);
            }
        }

        if (addressLines.length) {
            result.address = normalizeWhitespace(addressLines.join('\n'));
        }

        return result;
    }

    function extractCustomerName(text) {
        var source = String(text || '');
        var labelledLines = extractLabelledFromLines(source);
        if (labelledLines.name) {
            return labelledLines.name;
        }

        var labelledName = labelledValue(source, NAME_LABELS);
        if (labelledName) {
            labelledName = stripKnownLabel(labelledName, NAME_LABELS);
            if (looksLikeName(labelledName)) {
                return labelledName;
            }
        }

        var naturalPatterns = [
            /\bmy\s+name\s+is\s+([A-Za-z\u0D80-\u0DFF][A-Za-z\u0D80-\u0DFF .'\-]{1,60})/i,
            /\bi\s+am\s+([A-Za-z][A-Za-z .'\-]{1,60})/i,
            /\bthis\s+is\s+([A-Za-z][A-Za-z .'\-]{1,60})/i,
            /\bmage\s+nama\s+([A-Za-z\u0D80-\u0DFF][\p{L}\p{M} .'\-]{1,60})/iu,
            /\bmage\s+name\s+([A-Za-z\u0D80-\u0DFF][\p{L}\p{M} .'\-]{1,60})/iu,
            /(?:^|[\n,;])\s*nama\s*[:\-–]?\s*([A-Za-z\u0D80-\u0DFF][\p{L}\p{M} .'\-]{1,60})/iu,
            /(?:^|[\n,;])\s*නම\s*[:\-–]?\s*([A-Za-z\u0D80-\u0DFF][\p{L}\p{M} .'\-]{1,60})/iu,
            /මගේ\s*නම\s*[:\-–]?\s*([A-Za-z\u0D80-\u0DFF][\p{L}\p{M} .'\-]{1,60})/iu,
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
            candidate = stripKnownLabel(candidate, NAME_LABELS);
            if (looksLikeName(candidate)) {
                return candidate;
            }
        }

        return null;
    }

    function trimAddressCandidate(value) {
        var candidate = normalizeWhitespace(value);
        candidate = candidate.split(
            /\b(?:phone|mobile|contact|telephone|whatsapp|tp|call\s+me|qty|quantity|num\s*eka|phone\s*eka)\b/i
        )[0];
        candidate = stripPhonesFromText(candidate);
        candidate = candidate.replace(/\b(?:order|price|amount|postal|ref)\b[\s\S]*$/i, '').trim();
        candidate = candidate.replace(/[.;]+$/g, '').trim();
        return candidate;
    }

    function extractAddress(text) {
        var source = String(text || '');
        var labelledLines = extractLabelledFromLines(source);
        if (labelledLines.address && labelledLines.address.length >= 3 && !isLikelyPhoneCandidate(labelledLines.address)) {
            return trimAddressCandidate(labelledLines.address);
        }

        var labelled = labelledMultilineValue(source, ADDRESS_LABELS);
        if (labelled && labelled.length >= 3 && !isLikelyPhoneCandidate(labelled)) {
            return trimAddressCandidate(labelled);
        }

        var naturalPatterns = [
            /\b(?:deliver(?:y)?\s+to|send\s+to|shipping\s+to)\s*[:\-–]?\s*([^\n]{5,200})/i,
            /\b(?:address\s+is|my\s+address\s+is)\s*[:\-–]?\s*([^\n]{5,200})/i,
            /ලිපිනය\s*[:\-–]?\s*([^\n]{3,200})/i,
            /(?:^|\n)\s*(?:lipinaya|address\s*eka|delivery\s*address\s*eka)\s*[:\-–]?\s*([^\n]{5,200})/i,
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
        var labelledLines = extractLabelledFromLines(text);
        var labelled = labelledLines.city || labelledValue(text, CITY_LABELS);
        if (!labelled || isLikelyPhoneCandidate(labelled) || labelled.length > 60) {
            return null;
        }

        return labelled.replace(/[.,;]+$/, '');
    }

    function extractDistrict(text) {
        var labelledLines = extractLabelledFromLines(text);
        var labelled = labelledLines.district || labelledValue(text, DISTRICT_LABELS);
        if (!labelled || isLikelyPhoneCandidate(labelled) || labelled.length > 60) {
            return null;
        }

        return labelled.replace(/[.,;]+$/, '');
    }

    function extractQuantity(text) {
        var source = String(text || '');

        var labelled = labelledValue(source, QTY_LABELS);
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

    function buildLocationIndex() {
        var catalog = locationsCatalog();
        if (!catalog) {
            return null;
        }

        var townsByName = {};
        var keys = [];

        function addKey(alias, townName, districtName, kind) {
            var key = String(alias || '').trim();
            if (!key) {
                return;
            }
            var lower = key.toLowerCase();
            if (!townsByName[lower]) {
                townsByName[lower] = [];
                keys.push(lower);
            }
            townsByName[lower].push({
                alias: key,
                town: townName,
                district: districtName,
                kind: kind,
            });
        }

        (catalog.towns || []).forEach(function (row) {
            var town = Array.isArray(row) ? row[0] : row.name;
            var district = Array.isArray(row) ? row[1] : row.district;
            if (!town || !district) {
                return;
            }
            addKey(town, town, district, 'town');
        });

        Object.keys(catalog.aliases || {}).forEach(function (alias) {
            var canonical = catalog.aliases[alias];
            var matches = (catalog.towns || []).filter(function (row) {
                var town = Array.isArray(row) ? row[0] : row.name;
                return String(town).toLowerCase() === String(canonical).toLowerCase();
            });
            if (matches.length === 1) {
                var only = matches[0];
                addKey(alias, Array.isArray(only) ? only[0] : only.name, Array.isArray(only) ? only[1] : only.district, 'alias');
            } else if (matches.length > 1) {
                var preferred = matches.find(function (row) {
                    var district = Array.isArray(row) ? row[1] : row.district;
                    return String(district).toLowerCase() === String(canonical).toLowerCase();
                }) || matches[0];
                addKey(
                    alias,
                    Array.isArray(preferred) ? preferred[0] : preferred.name,
                    Array.isArray(preferred) ? preferred[1] : preferred.district,
                    'alias'
                );
            }
        });

        var districtKeys = {};
        (catalog.districts || []).forEach(function (district) {
            districtKeys[String(district).toLowerCase()] = district;
        });
        Object.keys(catalog.districtAliases || {}).forEach(function (alias) {
            districtKeys[String(alias).toLowerCase()] = catalog.districtAliases[alias];
        });

        keys.sort(function (a, b) {
            return b.length - a.length;
        });

        return {
            townsByName: townsByName,
            keys: keys,
            districtKeys: districtKeys,
        };
    }

    function getLocationIndex() {
        if (!locationIndex) {
            locationIndex = buildLocationIndex();
        }
        return locationIndex;
    }

    function resolveDistrictName(value) {
        var index = getLocationIndex();
        if (!index || !value) {
            return null;
        }

        return index.districtKeys[String(value).trim().toLowerCase()] || null;
    }

    function resolveTownEntries(value) {
        var index = getLocationIndex();
        if (!index || !value) {
            return [];
        }

        return index.townsByName[String(value).trim().toLowerCase()] || [];
    }

    function resolveTownName(value, districtHint) {
        var entries = resolveTownEntries(value);
        if (!entries.length) {
            return null;
        }

        if (districtHint) {
            var hinted = entries.filter(function (entry) {
                return String(entry.district).toLowerCase() === String(districtHint).toLowerCase();
            });
            if (hinted.length === 1) {
                return hinted[0];
            }
            if (hinted.length > 1) {
                return hinted[0];
            }
        }

        var uniqueDistricts = {};
        entries.forEach(function (entry) {
            uniqueDistricts[entry.district] = true;
        });
        if (Object.keys(uniqueDistricts).length !== 1) {
            return null;
        }

        return entries[0];
    }

    function findLocationMatches(text) {
        var index = getLocationIndex();
        var source = String(text || '');
        var haystack = source.toLowerCase();
        var matches = [];

        if (!index || !source) {
            return matches;
        }

        index.keys.forEach(function (key) {
            if (key.length < 4 || /^\d+$/.test(key)) {
                return;
            }

            var from = 0;
            while (from < haystack.length) {
                var at = haystack.indexOf(key, from);
                if (at === -1) {
                    break;
                }

                var before = at === 0 ? '' : source.charAt(at - 1);
                var afterIndex = at + key.length;
                var after = afterIndex >= source.length ? '' : source.charAt(afterIndex);
                var bounded = !isLetterOrMark(before) && !isLetterOrMark(after);
                if (bounded) {
                    var entries = index.townsByName[key] || [];
                    var rest = source.slice(afterIndex);
                    var weak = ROAD_SUFFIX.test(rest);
                    entries.forEach(function (entry) {
                        matches.push({
                            start: at,
                            end: afterIndex,
                            length: key.length,
                            town: entry.town,
                            district: entry.district,
                            kind: entry.kind,
                            weak: weak,
                        });
                    });
                }

                from = at + 1;
            }
        });

        matches.sort(function (a, b) {
            if (b.length !== a.length) {
                return b.length - a.length;
            }
            return a.start - b.start;
        });

        var occupied = [];
        return matches.filter(function (match) {
            var overlapping = occupied.find(function (range) {
                return match.start < range.end && match.end > range.start;
            });
            if (overlapping) {
                return overlapping.start === match.start && overlapping.end === match.end;
            }
            occupied.push({ start: match.start, end: match.end });
            return true;
        });
    }

    function chooseTownMatch(matches, districtHint) {
        var usable = matches.filter(function (match) {
            return !match.weak;
        });
        if (!usable.length) {
            usable = [];
        }

        if (districtHint) {
            var hinted = usable.filter(function (match) {
                return String(match.district).toLowerCase() === String(districtHint).toLowerCase();
            });
            if (hinted.length) {
                usable = hinted;
            }
        }

        if (!usable.length) {
            return null;
        }

        usable.sort(function (a, b) {
            if (a.kind === 'alias' && b.kind !== 'alias') {
                return -1;
            }
            if (b.kind === 'alias' && a.kind !== 'alias') {
                return 1;
            }
            if (b.start !== a.start) {
                return b.start - a.start;
            }
            return b.length - a.length;
        });

        var chosen = usable[0];
        var samePlace = usable.filter(function (match) {
            return match.start === chosen.start && match.town === chosen.town;
        });
        var districts = {};
        samePlace.forEach(function (match) {
            districts[match.district] = true;
        });
        if (Object.keys(districts).length > 1 && !districtHint) {
            return null;
        }

        return chosen;
    }

    function matchLocation(text, options) {
        var opts = options || {};
        var labelledCity = opts.city || null;
        var labelledDistrict = opts.district || null;
        var resolvedDistrict = labelledDistrict ? (resolveDistrictName(labelledDistrict) || labelledDistrict) : null;
        var resolvedTown = labelledCity ? resolveTownName(labelledCity, resolvedDistrict) : null;

        if (resolvedTown) {
            return {
                city: resolvedTown.town,
                district: resolvedTown.district,
                matched: true,
            };
        }

        var searchText = String(text || '');
        var matches = findLocationMatches(searchText);
        var chosen = chooseTownMatch(matches, resolvedDistrict);
        if (chosen) {
            return {
                city: chosen.town,
                district: chosen.district,
                matched: true,
            };
        }

        if (labelledCity && !resolvedTown) {
            return {
                city: labelledCity,
                district: resolvedDistrict && resolveDistrictName(resolvedDistrict) ? resolvedDistrict : null,
                matched: false,
            };
        }

        if (resolvedDistrict && resolveDistrictName(resolvedDistrict)) {
            return {
                city: null,
                district: resolveDistrictName(resolvedDistrict),
                matched: true,
            };
        }

        return {
            city: labelledCity || null,
            district: labelledDistrict || null,
            matched: false,
        };
    }

    function isLocationOnlyValue(value) {
        var text = collapseInternalSpace(value);
        if (!text) {
            return false;
        }

        var location = matchLocation(text, {});
        if (!location || (!location.city && !location.district)) {
            return false;
        }

        var remainder = text;
        if (location.city) {
            remainder = remainder.replace(new RegExp(location.city.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'ig'), ' ');
        }
        remainder = remainder.replace(/[,\-./]/g, ' ');
        remainder = collapseInternalSpace(remainder);

        var aliases = [];
        var catalog = locationsCatalog();
        if (catalog) {
            Object.keys(catalog.aliases || {}).forEach(function (alias) {
                aliases.push(alias);
            });
            Object.keys(catalog.districtAliases || {}).forEach(function (alias) {
                aliases.push(alias);
            });
        }

        aliases.forEach(function (alias) {
            if (remainder.toLowerCase() === String(alias).toLowerCase()) {
                remainder = '';
            }
        });

        return remainder === '' || remainder.toLowerCase() === String(location.district || '').toLowerCase();
    }

    function remainingContentLines(text) {
        return stripPhonesFromText(text)
            .split('\n')
            .map(function (line) {
                return collapseInternalSpace(line);
            })
            .filter(function (line) {
                if (!line) {
                    return false;
                }
                if (CONVERSATIONAL_LINE.test(line) && !looksLikeAddress(line)) {
                    return false;
                }
                if (lineStartsWithLabel(line, PHONE_LABELS) || lineStartsWithLabel(line, QTY_LABELS)) {
                    return false;
                }
                if (lineStartsWithLabel(line, NAME_LABELS) || lineStartsWithLabel(line, ADDRESS_LABELS)) {
                    return false;
                }
                if (lineStartsWithLabel(line, CITY_LABELS) || lineStartsWithLabel(line, DISTRICT_LABELS)) {
                    return false;
                }
                return true;
            });
    }

    function splitNameAndAddress(value) {
        var text = collapseInternalSpace(stripPhonesFromText(value));
        if (!text) {
            return { name: null, address: null };
        }

        if (isLocationOnlyValue(text)) {
            return { name: null, address: text };
        }

        if (looksLikeName(text) && !looksLikeAddress(text)) {
            return { name: text, address: null };
        }

        var commaParts = text.split(',').map(collapseInternalSpace).filter(Boolean);
        if (commaParts.length >= 2 && looksLikeName(commaParts[0])) {
            var addressFromComma = commaParts.slice(1).join(', ');
            if (looksLikeAddress(addressFromComma) || commaParts.length >= 3) {
                return {
                    name: commaParts[0],
                    address: addressFromComma,
                };
            }
        }

        var addressStart = text.search(/(?:^|\s)(?:\d{1,5}|no\.?|අංක)\b/i);
        if (addressStart > 0) {
            var namePart = collapseInternalSpace(text.slice(0, addressStart));
            var addressPart = collapseInternalSpace(text.slice(addressStart));
            if (looksLikeName(namePart) && looksLikeAddress(addressPart)) {
                return { name: namePart, address: addressPart };
            }
        }

        var location = matchLocation(text, {});
        if (location && location.city) {
            var cityIndex = text.toLowerCase().lastIndexOf(String(location.city).toLowerCase());
            if (cityIndex > 0) {
                var beforeCity = collapseInternalSpace(text.slice(0, cityIndex));
                if (looksLikeName(beforeCity)) {
                    return {
                        name: beforeCity,
                        address: collapseInternalSpace(text.slice(cityIndex)),
                    };
                }
            }
        }

        if (looksLikeAddress(text) && !looksLikeName(text)) {
            return { name: null, address: text };
        }

        return { name: null, address: null };
    }

    function inferUnlabelledDetails(text, current) {
        var inferred = {
            name: current.name || null,
            address: current.address || null,
        };
        var lines = remainingContentLines(text);

        if (!inferred.name || !inferred.address) {
            var nameLines = lines.filter(function (line) {
                return looksLikeName(line) && !isLocationOnlyValue(line);
            });
            var addressLines = lines.filter(function (line) {
                return isLocationOnlyValue(line) || (looksLikeAddress(line) && !looksLikeName(line));
            });

            if (!inferred.name && nameLines.length === 1) {
                inferred.name = nameLines[0];
            }

            if (!inferred.address && addressLines.length) {
                inferred.address = addressLines.join(', ');
            }
        }

        if ((!inferred.name || !inferred.address) && lines.length === 1) {
            var split = splitNameAndAddress(lines[0]);
            if (!inferred.name && split.name) {
                inferred.name = split.name;
            }
            if (!inferred.address && split.address) {
                inferred.address = split.address;
            }
        }

        if (!inferred.address && inferred.name && lines.length > 1) {
            var leftover = lines.filter(function (line) {
                return line !== inferred.name;
            });
            if (leftover.length && leftover.every(function (line) {
                return looksLikeAddress(line) || looksLikeName(line) === false;
            })) {
                var joined = leftover.join(', ');
                if (looksLikeAddress(joined)) {
                    inferred.address = joined;
                }
            }
        }

        if (inferred.address) {
            inferred.address = trimAddressCandidate(inferred.address);
            if (!inferred.address || inferred.address.length < 3) {
                inferred.address = current.address || null;
            }
        }

        if (inferred.name && !looksLikeName(inferred.name)) {
            inferred.name = current.name || null;
        }

        return inferred;
    }

    function mapExtractedDetailsToCreateOrderFields(extracted) {
        var details = extracted || {};
        return {
            customer_name: details.customerName || null,
            primary_phone: details.primaryPhone || null,
            secondary_phone: details.secondaryPhone || null,
            address_line1: details.address || null,
            city_name: details.city || null,
            district_name: details.district || null,
            quantity: details.quantity === undefined ? null : details.quantity,
        };
    }

    function planCreateOrderAutoFill(extracted, currentValues) {
        var mapped = mapExtractedDetailsToCreateOrderFields(extracted);
        var current = currentValues || {};
        var updates = {};

        Object.keys(mapped).forEach(function (key) {
            var next = mapped[key];
            if (next === null || next === undefined || next === '') {
                return;
            }
            updates[key] = next;
        });

        return {
            updates: updates,
            current: current,
        };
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
        var source = String(text || '');
        var phones = extractPhoneNumbers(source);
        var customerName = extractCustomerName(source);
        var address = extractAddress(source);
        var labelledCity = extractCity(source);
        var labelledDistrict = extractDistrict(source);
        var quantity = extractQuantity(source);

        if (!customerName || !address) {
            var inferred = inferUnlabelledDetails(source, {
                name: customerName,
                address: address,
            });
            customerName = customerName || inferred.name;
            address = address || inferred.address;
        }

        if (address) {
            address = trimAddressCandidate(address);
            if (customerName && address.toLowerCase().indexOf(customerName.toLowerCase()) === 0) {
                address = collapseInternalSpace(address.slice(customerName.length).replace(/^[,.\-–:\s]+/, ''));
            }
        }

        var location = matchLocation(
            [address, labelledCity, labelledDistrict].filter(Boolean).join('\n') || source,
            {
                city: labelledCity,
                district: labelledDistrict,
            }
        );
        if (!location.city && address) {
            location = matchLocation(source, {
                city: labelledCity,
                district: labelledDistrict || location.district,
            });
        }

        var city = location.city || labelledCity;
        var district = location.district || labelledDistrict;
        if (city && !district) {
            var town = resolveTownName(city, labelledDistrict);
            if (town) {
                city = town.town;
                district = town.district;
            }
        }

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
        normalizeSriLankanPhone: normalizeSriLankanPhone,
        matchLocation: matchLocation,
        resolveTownName: resolveTownName,
        resolveDistrictName: resolveDistrictName,
        mapExtractedDetailsToCreateOrderFields: mapExtractedDetailsToCreateOrderFields,
        planCreateOrderAutoFill: planCreateOrderAutoFill,
    };
}));

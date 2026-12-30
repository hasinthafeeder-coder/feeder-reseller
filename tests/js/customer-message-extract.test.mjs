import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const jsDir = path.resolve(
    path.dirname(fileURLToPath(import.meta.url)),
    '../../public/assets/js/custom'
);
const locationsPath = path.join(jsDir, 'customer-message-locations.js');
const extractPath = path.join(jsDir, 'customer-message-extract.js');

const sandbox = { console };
sandbox.globalThis = sandbox;
vm.runInNewContext(fs.readFileSync(locationsPath, 'utf8'), sandbox);
vm.runInNewContext(fs.readFileSync(extractPath, 'utf8'), sandbox);
const extract = sandbox.FeederCustomerMessageExtract;

assert.ok(extract, 'FeederCustomerMessageExtract should be defined');

function run(name, fn) {
    try {
        fn();
        console.log('PASS  ' + name);
        return true;
    } catch (error) {
        console.error('FAIL  ' + name);
        console.error('      ' + (error && error.message ? error.message : error));
        return false;
    }
}

let passed = 0;
let failed = 0;

function check(name, fn) {
    if (run(name, fn)) {
        passed += 1;
    } else {
        failed += 1;
    }
}

check('1. structured English name/phone/address', () => {
    const result = extract.extractCustomerDetails(`
Name: Nimal Perera
Phone: 0771234567
Address: No 12, Main Street, Gampaha
`);
    assert.equal(result.customerName, 'Nimal Perera');
    assert.equal(result.primaryPhone, '0771234567');
    assert.match(result.address, /No 12, Main Street, Gampaha/);
});

check('2. natural English conversational message', () => {
    const result = extract.extractCustomerDetails(
        'Hi, my name is Kasun Silva. Please deliver to 45 Lake Road, Negombo. Call me on 071 234 5678.'
    );
    assert.equal(result.customerName, 'Kasun Silva');
    assert.equal(result.primaryPhone, '0712345678');
    assert.match(result.address, /45 Lake Road, Negombo/);
});

check('3. Sinhala/Singlish supported patterns', () => {
    const result = extract.extractCustomerDetails(
        'Mage nama Sunil Fernando\nPhone eka 077-987-6543\nලිපිනය: 23 Temple Road, Kandy'
    );
    assert.equal(result.customerName, 'Sunil Fernando');
    assert.equal(result.primaryPhone, '0779876543');
    assert.match(result.address, /23 Temple Road, Kandy/);
});

check('4. mixed structured and conversational content', () => {
    const result = extract.extractCustomerDetails(`
Hello I want this item
Customer Name: Amal Jayasuriya
Mobile: +94771234567
Please send to my home
Address: 7/2, Flower Avenue,
Colombo 05
Qty: 2
`);
    assert.equal(result.customerName, 'Amal Jayasuriya');
    assert.equal(result.primaryPhone, '0771234567');
    assert.match(result.address, /7\/2, Flower Avenue/);
    assert.match(result.address, /Colombo 05/);
    assert.equal(result.quantity, 2);
});

check('5. phone with spaces, hyphens, +94', () => {
    assert.equal(
        JSON.stringify(extract.extractPhoneNumbers('Contact: +94 77-123-4567')),
        JSON.stringify(['0771234567'])
    );
    assert.equal(
        JSON.stringify(extract.extractPhoneNumbers('TP: 077 123 4567')),
        JSON.stringify(['0771234567'])
    );
});

check('6. two phone numbers', () => {
    const result = extract.extractCustomerDetails(`
Name: Ruwan
Phone: 0771112233
WhatsApp: 0719988776
Address: Matara
`);
    assert.equal(result.primaryPhone, '0771112233');
    assert.equal(result.secondaryPhone, '0719988776');
});

check('7. multiline address with commas and numbers', () => {
    const address = extract.extractAddress(`
Address: House 14B, 2nd Cross Street,
Near the temple, Ja-Ela
Phone: 0775556677
`);
    assert.match(address, /House 14B, 2nd Cross Street/);
    assert.match(address, /Near the temple, Ja-Ela/);
});

check('8. missing name or address', () => {
    const result = extract.extractCustomerDetails('Phone: 0771234567\nPlease call me');
    assert.equal(result.customerName, null);
    assert.equal(result.address, null);
    assert.equal(result.primaryPhone, '0771234567');
    assert.ok(result.needsReviewFields.includes('customer_name'));
    assert.ok(result.needsReviewFields.includes('address_line1'));
});

check('9. ambiguous numbers are not phones or quantity', () => {
    const result = extract.extractCustomerDetails(
        'Order #45821 postal 11500 ref 20240115 amount 3500 pieces available'
    );
    assert.equal(result.primaryPhone, null);
    assert.equal(result.quantity, null);
    assert.equal(JSON.stringify(extract.extractPhoneNumbers('Order 45821 code 11500')), '[]');
});

check('10. extractor never invents missing details', () => {
    const result = extract.extractCustomerDetails('I want to buy this product today');
    assert.equal(result.customerName, null);
    assert.equal(result.primaryPhone, null);
    assert.equal(result.secondaryPhone, null);
    assert.equal(result.address, null);
    assert.equal(result.city, null);
    assert.equal(result.district, null);
    assert.equal(result.quantity, null);
});

check('labelled city and district only', () => {
    const result = extract.extractCustomerDetails(`
Name: Nuwan
Phone: 0770001122
Address: Some road
City: Negombo
District: Gampaha
`);
    assert.equal(result.city, 'Negombo');
    assert.equal(result.district, 'Gampaha');
});

check('entire message is not treated as a name', () => {
    assert.equal(
        extract.extractCustomerName('Please deliver ASAP thank you very much for your help'),
        null
    );
});

function mapToForm(extracted, current = {}) {
    const mapped = extract.mapExtractedDetailsToCreateOrderFields(extracted);
    const plan = extract.planCreateOrderAutoFill(extracted, current);
    const form = {
        customer_name: current.customer_name || '',
        primary_phone: current.primary_phone || '',
        secondary_phone: current.secondary_phone || '',
        address_line1: current.address_line1 || '',
        city_name: current.city_name || '',
        district_name: current.district_name || '',
    };

    Object.entries(plan.updates).forEach(([key, value]) => {
        if (Object.prototype.hasOwnProperty.call(form, key)) {
            form[key] = value;
        }
    });

    return { mapped, form };
}

check('11. separate-line English message maps to Create Order fields', () => {
    const extracted = extract.extractCustomerDetails(`
Nimal Perera
0771234567
No 12, Main Street, Gampaha
`);
    const { mapped, form } = mapToForm(extracted);
    assert.equal(mapped.customer_name, 'Nimal Perera');
    assert.equal(mapped.primary_phone, '0771234567');
    assert.equal(mapped.address_line1.includes('No 12, Main Street, Gampaha'), true);
    assert.equal(form.customer_name, 'Nimal Perera');
    assert.equal(form.primary_phone, '0771234567');
    assert.match(form.address_line1, /Gampaha/);
    assert.equal(extracted.city.toLowerCase(), 'gampaha');
    assert.equal(extracted.district, 'Gampaha');
});

check('12. labelled English Tel/Address fields', () => {
    const result = extract.extractCustomerDetails(`
Name: Ruwan Kumara
Address: No 23, Lake Road, Kurunegala
Tel: 0712345678
`);
    assert.equal(result.customerName, 'Ruwan Kumara');
    assert.equal(result.primaryPhone, '0712345678');
    assert.match(result.address, /No 23, Lake Road, Kurunegala/);
    assert.equal(result.city, 'Kurunegala');
    assert.equal(result.district, 'Kurunegala');
});

check('13. single-line unlabelled message', () => {
    const result = extract.extractCustomerDetails(
        'Sunil Perera 45 Galle Road Panadura 0761234567'
    );
    assert.equal(result.customerName, 'Sunil Perera');
    assert.equal(result.primaryPhone, '0761234567');
    assert.match(result.address, /45 Galle Road Panadura/);
    assert.equal(result.city, 'Panadura');
    assert.equal(result.district, 'Kalutara');
});

check('14. Singlish labels and conversational prefixes', () => {
    const result = extract.extractCustomerDetails(`
mage nama Ruwan Kumara
lipinaya 23 lake road kurunegala
num eka 0712345678
`);
    assert.equal(result.customerName, 'Ruwan Kumara');
    assert.equal(result.primaryPhone, '0712345678');
    assert.match(result.address, /23 lake road kurunegala/i);
    assert.equal(result.city, 'Kurunegala');
    assert.equal(result.customerName.includes('mage'), false);
});

check('15. Sinhala names, labels, and addresses', () => {
    const labelled = extract.extractCustomerDetails(`
නම රුවන් කුමාර
ලිපිනය අංක 23 වැව පාර කුරුණෑගල
දුරකථන අංකය 0712345678
`);
    assert.equal(labelled.customerName, 'රුවන් කුමාර');
    assert.equal(labelled.primaryPhone, '0712345678');
    assert.match(labelled.address, /අංක 23/);
    assert.equal(labelled.city, 'Kurunegala');
    assert.equal(labelled.district, 'Kurunegala');

    const unlabelled = extract.extractCustomerDetails(`
රුවන් කුමාර
0712345678
අංක 23, වැව පාර, කුරුණෑගල
`);
    assert.equal(unlabelled.customerName, 'රුවන් කුමාර');
    assert.match(unlabelled.address, /වැව පාර/);
    assert.equal(unlabelled.city, 'Kurunegala');
});

check('16. mobile numbers with spaces, hyphens, and international prefixes', () => {
    assert.equal(
        JSON.stringify(extract.extractPhoneNumbers('+94 71 234 5678')),
        JSON.stringify(['0712345678'])
    );
    assert.equal(
        JSON.stringify(extract.extractPhoneNumbers('0094 71 234 5678')),
        JSON.stringify(['0712345678'])
    );
    assert.equal(
        JSON.stringify(extract.extractPhoneNumbers('(077) 123-4567')),
        JSON.stringify(['0771234567'])
    );
    assert.equal(extract.normalizeSriLankanPhone('+94 71 234 5678'), '0712345678');
    assert.equal(extract.normalizeSriLankanPhone('0094 71 234 5678'), '0712345678');
});

check('17. landline as secondary number', () => {
    const result = extract.extractCustomerDetails(`
Name: Amal Perera
Phone: 0771112233
Tel: 011 234 5678
Address: 10 High Level Road, Maharagama
`);
    assert.equal(result.primaryPhone, '0771112233');
    assert.equal(result.secondaryPhone, '0112345678');
    assert.equal(result.city, 'Maharagama');
    assert.equal(result.district, 'Colombo');

    const kandyLandline = extract.extractPhoneNumbers('Call 081-234-5678 or 091 234 5678');
    assert.equal(JSON.stringify(kandyLandline), JSON.stringify(['0812345678', '0912345678']));
});

check('18. no phone or only one phone', () => {
    const none = extract.extractCustomerDetails('Name: Kasun\nAddress: Negombo');
    assert.equal(none.primaryPhone, null);
    assert.equal(none.secondaryPhone, null);
    assert.equal(none.customerName, 'Kasun');

    const one = extract.extractCustomerDetails('Name: Kasun\nPhone: 0712345678\nAddress: Negombo');
    assert.equal(one.primaryPhone, '0712345678');
    assert.equal(one.secondaryPhone, null);
});

check('19. house numbers, order IDs, and prices are not phones', () => {
    const result = extract.extractCustomerDetails(
        'No 23, Lake Road, Kurunegala order 45821 price 3500 postal 60000 ref 20240115'
    );
    assert.equal(result.primaryPhone, null);
    assert.equal(JSON.stringify(extract.extractPhoneNumbers('Order #45821 postal 11500 amount 3500')), '[]');
    assert.equal(extract.normalizeSriLankanPhone('45821'), null);
    assert.equal(extract.normalizeSriLankanPhone('11500'), null);
});

check('20. Sinhala and English town matching with district', () => {
    const english = extract.extractCustomerDetails('Address: 12 Lake Road, Panadura');
    assert.equal(english.city, 'Panadura');
    assert.equal(english.district, 'Kalutara');

    const sinhala = extract.extractCustomerDetails('ලිපිනය: 12 High Level Road, මහරගම');
    assert.equal(sinhala.city, 'Maharagama');
    assert.equal(sinhala.district, 'Colombo');

    const kandy = extract.matchLocation('මහනුවර', {});
    assert.equal(kandy.city, 'Kandy');
    assert.equal(kandy.district, 'Kandy');
});

check('21. unknown towns and ambiguous road names', () => {
    const unknown = extract.extractCustomerDetails('Address: No 10, Mystery Lane, Fakelandia');
    assert.equal(unknown.city, null);
    assert.equal(unknown.district, null);
    assert.match(unknown.address, /Fakelandia/);

    const roadOnly = extract.matchLocation('45 Galle Road', {});
    assert.equal(roadOnly.city, null);

    const ambiguous = extract.matchLocation('Siyabalape', {});
    assert.equal(ambiguous.city, null);
});

check('22. missing fields do not overwrite existing form values', () => {
    const extracted = extract.extractCustomerDetails('Phone: 0771234567');
    const current = {
        customer_name: 'Existing Name',
        primary_phone: '0710000000',
        address_line1: 'Existing Address',
        city_name: 'Negombo',
        district_name: 'Gampaha',
    };
    const plan = extract.planCreateOrderAutoFill(extracted, current);
    assert.equal(plan.updates.customer_name, undefined);
    assert.equal(plan.updates.address_line1, undefined);
    assert.equal(plan.updates.city_name, undefined);
    assert.equal(plan.updates.primary_phone, '0771234567');

    const kept = {
        ...current,
        ...Object.fromEntries(
            Object.entries(plan.updates).filter(([, value]) => value)
        ),
    };
    assert.equal(kept.customer_name, 'Existing Name');
    assert.equal(kept.address_line1, 'Existing Address');
    assert.equal(kept.primary_phone, '0771234567');
});

check('23. duplicate and malformed phone numbers', () => {
    assert.equal(
        JSON.stringify(extract.extractPhoneNumbers('0771234567 / 077 123 4567')),
        JSON.stringify(['0771234567'])
    );
    assert.equal(extract.normalizeSriLankanPhone('071234567'), null);
    assert.equal(extract.normalizeSriLankanPhone('0731234567'), null);
    assert.equal(extract.normalizeSriLankanPhone('0123456789'), null);
    assert.equal(
        JSON.stringify(extract.extractPhoneNumbers('071234567 and 0731234567')),
        '[]'
    );
});

check('24. comma-separated mixed format', () => {
    const result = extract.extractCustomerDetails(
        'Ruwan Kumara, 0712345678, No 23, Lake Road, Kurunegala'
    );
    const { form } = mapToForm(result);
    assert.equal(form.customer_name, 'Ruwan Kumara');
    assert.equal(form.primary_phone, '0712345678');
    assert.match(form.address_line1, /Lake Road/);
    assert.equal(form.city_name, 'Kurunegala');
    assert.equal(form.district_name, 'Kurunegala');
});

console.log('');
console.log(passed + ' passed, ' + failed + ' failed');
process.exit(failed === 0 ? 0 : 1);

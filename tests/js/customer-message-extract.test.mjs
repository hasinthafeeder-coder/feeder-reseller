import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const extractPath = path.resolve(
    path.dirname(fileURLToPath(import.meta.url)),
    '../../public/assets/js/custom/customer-message-extract.js'
);

const sandbox = { console };
sandbox.globalThis = sandbox;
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

console.log('');
console.log(passed + ' passed, ' + failed + ' failed');
process.exit(failed === 0 ? 0 : 1);

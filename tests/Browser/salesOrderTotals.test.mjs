import assert from 'node:assert/strict';
import test from 'node:test';
import { previewSale } from '../../resources/js/Utils/salesOrderTotals.ts';

test('quantity edits keep historical discounts with the matching prices on repeated variants', () => {
  const inputs = {
    discountType: 'flat', discountValue: '0',
    lines: [
      { product_variant_id: 1, sale_unit_id: null, quantity: 1, unit_price: '10', line_discount: '0.125' },
      { product_variant_id: 1, sale_unit_id: null, quantity: 2, unit_price: '20', line_discount: '0.345' },
    ],
  };
  const saved = { inputs, totals: previewSale(inputs, 3, '0').totals, taxRate: '0' };
  const lines = inputs.lines.map(line => ({ ...line, quantity: 3 - line.quantity }));
  const result = previewSale({ ...inputs, lines }, 2, '0', saved);
  assert.equal(result.error, null);
  assert.deepEqual(result.lineTotals, ['19.88', '19.66']);
  assert.equal(result.totals.total, '39.54');
});

import { test } from 'node:test';import assert from 'node:assert/strict';
import { cheapestWithTies,safeExternal,validSaved,money } from '../src/domain.js';
test('formats Mexican pesos including centavos',()=>{assert.equal(money(1175.5),'$1,175.50');assert.equal(money(800),'$800.00');});
test('compares distinct stores using their lowest price and includes third place ties',()=>{
  const offers=[{store:'A',price:12000},{store:'A',price:10000},{store:'B',price:11000},{store:'C',price:15000},{store:'D',price:15000},{store:'E',price:16000}];
  assert.deepEqual(cheapestWithTies(offers).map(o=>[o.store,o.price]),[['A',10000],['B',11000],['C',15000],['D',15000]]);
});
test('external links reject script protocols and credentials',()=>{for(const value of ['javascript:alert(1)','http://shop.cl','https://user:password@shop.cl','not-a-url'])assert.equal(safeExternal(value),null);assert.equal(safeExternal('https://www.solodiscos.cl/ir/5'),'https://www.solodiscos.cl/ir/5');});
test('local lists reject malformed records',()=>{assert.deepEqual(validSaved([null,undefined,{}, {id:1,format:'dvd',title:'A',artist:'B'},{id:2,format:'cd',artist:'Queen',title:'Greatest Hits'}]).map(i=>i.id),[2]);assert.deepEqual(validSaved(null),[]);});

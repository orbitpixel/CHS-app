import test from 'node:test';
import assert from 'node:assert/strict';
import {hashPassword,verifyPassword,random,societyValid,escape,validPassword} from '../src/security.mjs';
test('password verification is salted and peppered',async()=>{
 const p='ExamplePassword123',pepper=random(),hash=await hashPassword(p,pepper);
 assert(await verifyPassword(p,pepper,hash));
 assert(!(await verifyPassword(p+'!',pepper,hash)));
 assert(!(await verifyPassword(p,random(),hash)));
 assert.notEqual(hash,await hashPassword(p,pepper));
});
test('input bounds and XSS encoding',()=>{
 assert(!validPassword('short')); assert(validPassword('long-password'));
 assert(!validPassword('x'.repeat(257)));
 assert(societyValid({name:'Society',slug:'society',timezone:'Asia/Kolkata',currency:'INR'}));
 assert(!societyValid({name:'Society',slug:'<script>',timezone:'Asia/Kolkata',currency:'INR'}));
 assert.equal(escape('<script>'), '&lt;script&gt;');
});

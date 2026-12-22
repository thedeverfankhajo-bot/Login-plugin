#!/usr/bin/env node
'use strict';

// End-to-end Bedrock wire-protocol test against a real PocketMine-MP process.
// These are independent RakNet/Bedrock clients, not mocked Player objects.
const bedrock = require('bedrock-protocol');

const HOST = process.env.BEDROCK_TEST_HOST || '127.0.0.1';
const PORT = Number(process.env.BEDROCK_TEST_PORT || 19132);
const TIMEOUT = 30000;
let assertions = 0;
const clients = [];

function assert(condition, message) {
  if (!condition) throw new Error('FAIL: ' + message);
  assertions++;
  console.log('PASS: ' + message);
}

function delay(ms) {
  return new Promise(resolve => setTimeout(resolve, ms));
}

function waitForEvent(emitter, event, timeout = TIMEOUT) {
  return new Promise((resolve, reject) => {
    const timer = setTimeout(() => {
      cleanup();
      reject(new Error('Timed out waiting for ' + event));
    }, timeout);
    const onEvent = (...args) => {
      cleanup();
      resolve(args);
    };
    const onError = error => {
      cleanup();
      reject(error instanceof Error ? error : new Error(String(error)));
    };
    function cleanup() {
      clearTimeout(timer);
      emitter.removeListener(event, onEvent);
      emitter.removeListener('error', onError);
    }
    emitter.once(event, onEvent);
    emitter.once('error', onError);
  });
}

function createPlayer(username) {
  const client = bedrock.createClient({
    host: HOST,
    port: PORT,
    username,
    offline: true,
    raknetBackend: 'jsp-raknet',
    connectTimeout: 25000,
    conLog: null
  });
  const forms = [];
  client.on('status', status => console.log(username + ' status: ' + JSON.stringify(status)));
  client.on('kick', reason => console.log(username + ' kicked: ' + JSON.stringify(reason)));
  client.on('close', reason => console.log(username + ' closed: ' + JSON.stringify(reason)));
  const waiters = [];
  client.on('modal_form_request', packet => {
    let json;
    try {
      json = JSON.parse(packet.data);
    } catch (error) {
      client.emit('test_form_error', error);
      return;
    }
    const form = { id: packet.form_id, json };
    const waiter = waiters.findIndex(item => item.predicate(form));
    if (waiter >= 0) {
      const item = waiters.splice(waiter, 1)[0];
      clearTimeout(item.timer);
      item.resolve(form);
    } else {
      forms.push(form);
    }
  });
  client.on('test_form_error', () => {});
  clients.push(client);

  return {
    username,
    client,
    waitForm(predicate, timeout = TIMEOUT) {
      const index = forms.findIndex(predicate);
      if (index >= 0) return Promise.resolve(forms.splice(index, 1)[0]);
      return new Promise((resolve, reject) => {
        const item = { predicate, resolve, reject, timer: null };
        item.timer = setTimeout(() => {
          const i = waiters.indexOf(item);
          if (i >= 0) waiters.splice(i, 1);
          reject(new Error(username + ': timed out waiting for form'));
        }, timeout);
        waiters.push(item);
      });
    },
    answer(form, value) {
      client.queue('modal_form_response', {
        form_id: form.id,
        has_response_data: true,
        data: JSON.stringify(value),
        has_cancel_reason: false
      });
    },
    close() {
      client.close();
    }
  };
}

function isCustomForm(form) {
  return form.json && form.json.type === 'custom_form';
}
function isMenu(form) {
  return form.json && form.json.type === 'form';
}
function titleIs(title) {
  return form => form.json && form.json.title === title;
}

async function register(player, password) {
  const form = await player.waitForm(isCustomForm);
  assert(form.json.content.length === 3, player.username + ' received real registration form payload');
  player.answer(form, [null, password, password]);
  const menu = await player.waitForm(isMenu);
  assert(menu.json.title === 'Account Menu', player.username + ' registration completed and account menu arrived');
  return menu;
}

async function login(player, password, expectedTitle) {
  const form = await player.waitForm(isCustomForm);
  assert(form.json.content.length === 2, player.username + ' received real login form payload');
  assert(form.json.title === expectedTitle, player.username + ' received expected language-specific login form');
  player.answer(form, [null, password]);
  return player.waitForm(isMenu);
}

async function main() {
  const alice = createPlayer('WireAlice');
  const bob = createPlayer('WireBob');

  await Promise.all([
    waitForEvent(alice.client, 'join'),
    waitForEvent(bob.client, 'join')
  ]);
  assert(true, 'two independent Bedrock protocol clients connected to the same PocketMine server');

  const [aliceMenu, bobMenu] = await Promise.all([
    register(alice, 'Alice-Strong-Password-42'),
    register(bob, 'Bob-Strong-Password-84')
  ]);
  assert(aliceMenu.json.buttons.length === 4 && bobMenu.json.buttons.length === 4,
    'both clients received the account menu independently');

  // Change only Alice's language preference through the actual Bedrock form packet.
  alice.answer(aliceMenu, 2);
  const aliceLanguage = await alice.waitForm(isMenu);
  assert(aliceLanguage.json.title === 'Language / Zaban' && aliceLanguage.json.buttons.length === 2,
    'Alice received the language selection form over the Bedrock connection');
  alice.answer(aliceLanguage, 1);
  const aliceFinglishMenu = await alice.waitForm(titleIs('Menu Hesab'));
  assert(aliceFinglishMenu.json.buttons[0].text === 'Taghire Ramz',
    'Alice received Finglish account menu after selecting Finglish');
  assert(bobMenu.json.title === 'Account Menu' && bobMenu.json.buttons[0].text === 'Change Password',
    'Bob menu remains English while Alice changes her own language');

  // Disconnect both actual network clients and reconnect with the same offline identities.
  alice.close();
  bob.close();
  await delay(1200);
  const aliceAgain = createPlayer('WireAlice');
  const bobAgain = createPlayer('WireBob');
  await Promise.all([
    waitForEvent(aliceAgain.client, 'join'),
    waitForEvent(bobAgain.client, 'join')
  ]);
  assert(true, 'both Bedrock clients reconnected using their original player identities');

  const [aliceLogin, bobLogin] = await Promise.all([
    aliceAgain.waitForm(isCustomForm),
    bobAgain.waitForm(isCustomForm)
  ]);
  assert(aliceLogin.json.title === 'Vorood', 'Alice persisted Finglish preference across reconnect');
  assert(bobLogin.json.title === 'Login', 'Bob retained independent English preference across reconnect');

  // A password belonging to Alice must not authenticate Bob.
  bobAgain.answer(bobLogin, [null, 'Alice-Strong-Password-42']);
  const rejectedBobLogin = await bobAgain.waitForm(isCustomForm);
  assert(rejectedBobLogin.json.title === 'Login', 'Bob cannot authenticate with Alice password');
  bobAgain.answer(rejectedBobLogin, [null, 'Bob-Strong-Password-84']);

  const [aliceAfterLogin, bobAfterLogin] = await Promise.all([
    loginFromKnownForm(aliceAgain, aliceLogin, 'Alice-Strong-Password-42', 'Vorood'),
    bobAgain.waitForm(isMenu)
  ]);
  assert(aliceAfterLogin.json.title === 'Menu Hesab', 'Alice authenticated and received her Finglish menu');
  assert(bobAfterLogin.json.title === 'Account Menu', 'Bob authenticated and received his English menu');
  assert(aliceAfterLogin.json.buttons[0].text === 'Taghire Ramz'
    && bobAfterLogin.json.buttons[0].text === 'Change Password',
    'simultaneous player sessions preserve separate language and account state');

  console.log('All ' + assertions + ' real Bedrock protocol assertions passed.');
}

async function loginFromKnownForm(player, form, password, expectedTitle) {
  assert(form.json.title === expectedTitle, player.username + ' login form language verified');
  player.answer(form, [null, password]);
  return player.waitForm(isMenu);
}

main().catch(error => {
  console.error(error && error.stack ? error.stack : error);
  process.exitCode = 1;
}).finally(async () => {
  for (const client of clients) {
    try { client.close(); } catch (_) {}
  }
  await delay(250);
});

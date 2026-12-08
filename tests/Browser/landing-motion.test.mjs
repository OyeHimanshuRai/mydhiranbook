import test from 'node:test';
import assert from 'node:assert/strict';
import { laptopPose } from '../../resources/js/landing.js';
import { readFile } from 'node:fs/promises';

const openAngle = -110 * Math.PI / 180;

test('laptop starts closed before the scroll scene and opens as its own scene is scrolled', () => {
    assert.deepEqual(laptopPose(80, 1400, 700), { open: 0, angle: -0, copy: 1 });
    const middle = laptopPose(-175, 1400, 700);
    assert.ok(middle.angle < 0 && middle.angle > openAngle);
    assert.ok(middle.open > 0 && middle.open < 1);
    assert.deepEqual(laptopPose(-700, 1400, 700), { open: 1, angle: openAngle, copy: 0 });
});

test('scrolling backwards closes it again and values stay bounded beyond both ends', () => {
    assert.deepEqual(laptopPose(-5000, 1400, 700), { open: 1, angle: openAngle, copy: 0 });
    assert.deepEqual(laptopPose(5000, 1400, 700), { open: 0, angle: -0, copy: 1 });
    assert.deepEqual(laptopPose(0, 700, 700), { open: 0, angle: -0, copy: 1 });
});

test('the self-hosted model retains its hinge, screen and source licence', async () => {
    const bytes = await readFile(new URL('../../public/models/landing/tevy-laptop.glb', import.meta.url));
    assert.equal(bytes.toString('ascii', 0, 4), 'glTF');
    assert.equal(bytes.readUInt32LE(8), bytes.length);
    const model = JSON.parse(bytes.toString('utf8', 20, 20 + bytes.readUInt32LE(12)));
    const hinge = model.nodes.find(node => node.name === 'lid');
    const screen = model.nodes.findIndex(node => node.name === 'screen');
    assert.ok(hinge.children.includes(screen), 'screen must move with the lid');
    assert.ok(Math.abs(2 * Math.atan2(hinge.rotation[0], hinge.rotation[3]) - openAngle) < 0.00001);
    assert.match(model.asset.copyright, /CC0 1\.0.*tevy\.dev/);
});

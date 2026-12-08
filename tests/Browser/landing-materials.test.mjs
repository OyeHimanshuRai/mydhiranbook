import test from 'node:test';
import assert from 'node:assert/strict';
import { BoxGeometry, Mesh, MeshStandardMaterial } from 'three';
import { matteDisplayBezel } from '../../resources/js/landing-laptop-materials.js';

test('the display-facing bezel is matte while the outside retains the original metal finish', () => {
    const metal = new MeshStandardMaterial({ metalness: 0.9, roughness: 0.35 });
    const shell = new Mesh(new BoxGeometry(3, 0.05, 2), metal);
    matteDisplayBezel(shell);
    assert.equal(shell.material[0], metal, 'the body still uses the supplied metal');
    assert.equal(metal.metalness, 0.9, 'other parts sharing this material stay unchanged');
    assert.equal(shell.material[1].metalness, 0);
    assert.equal(shell.material[1].envMapIntensity, 0);
    assert.equal(shell.material[1].roughness, 1);
    assert.equal(shell.geometry.groups.length, 2, 'only two material draws are needed');
    for (const group of shell.geometry.groups) {
        for (let index = group.start; index < group.start + group.count; index += 3) {
            const vertex = shell.geometry.index.getX(index);
            const inside = shell.geometry.attributes.normal.getY(vertex) < -0.5;
            assert.equal(group.materialIndex, inside ? 1 : 0, 'only the inside face loses its reflection');
        }
    }
});

export function matteDisplayBezel(shell) {
    const metal = shell.material;
    const matte = metal.clone();
    Object.assign(matte, {
        metalness: 0, roughness: 1, metalnessMap: null, roughnessMap: null, envMapIntensity: 0,
    });
    const geometry = shell.geometry;
    const normals = geometry.attributes.normal;
    const index = geometry.index;
    const outside = [];
    const inside = [];
    for (let offset = 0; offset < (index?.count ?? normals.count); offset += 3) {
        const triangle = [0, 1, 2].map(step => index ? index.getX(offset + step) : offset + step);
        const normalY = triangle.reduce((sum, vertex) => sum + normals.getY(vertex), 0) / 3;
        (normalY < -0.5 ? inside : outside).push(...triangle);
    }
    geometry.setIndex([...outside, ...inside]);
    geometry.clearGroups();
    geometry.addGroup(0, outside.length, 0);
    geometry.addGroup(outside.length, inside.length, 1);
    shell.material = [metal, matte];
}

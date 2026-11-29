import {
    ACESFilmicToneMapping, DirectionalLight, Float32BufferAttribute,
    Mesh, MeshBasicMaterial, PCFShadowMap, PerspectiveCamera, PlaneGeometry,
    PMREMGenerator, Scene, ShadowMaterial, SRGBColorSpace, TextureLoader, Vector3, WebGLRenderer,
} from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { KTX2Loader } from 'three/addons/loaders/KTX2Loader.js';
import { MeshoptDecoder } from 'three/addons/libs/meshopt_decoder.module.js';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { matteDisplayBezel } from './landing-laptop-materials.js';

export async function createLaptop(device) {
    const canvas = device.querySelector('canvas');
    const renderer = new WebGLRenderer({ canvas, alpha: true, antialias: true, powerPreference: 'low-power' });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio * 1.5, 2));
    renderer.toneMapping = ACESFilmicToneMapping;
    renderer.toneMappingExposure = 0.85;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = PCFShadowMap;
    const textures = new KTX2Loader().setWorkerLimit(1).detectSupport(renderer);
    let model;
    let picture;
    try {
        [model, picture] = await Promise.all([
            new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).setKTX2Loader(textures).loadAsync(device.dataset.laptopModel),
            new TextureLoader().loadAsync(device.dataset.laptopScreen),
        ]);
    } catch (error) {
        renderer.dispose();
        throw error;
    } finally {
        textures.dispose();
    }
    const scene = new Scene();
    const room = new RoomEnvironment();
    const reflections = new PMREMGenerator(renderer);
    const environment = reflections.fromScene(room, 0.04);
    scene.environment = environment.texture;
    scene.environmentIntensity = 0.9;
    room.dispose();
    reflections.dispose();
    const light = new DirectionalLight(0xffffff, 2);
    light.position.set(-0.3, 0.8, 0.5);
    light.castShadow = true;
    light.shadow.mapSize.set(1024, 1024);
    light.shadow.radius = 6;
    Object.assign(light.shadow.camera, { left: -0.4, right: 0.4, top: 0.4, bottom: -0.4, near: 0.1, far: 2 });
    light.shadow.bias = -0.0001;
    const ground = new Mesh(new PlaneGeometry(1.5, 1.5), new ShadowMaterial({ opacity: 0.18 }));
    ground.rotation.x = -Math.PI / 2;
    ground.position.y = -0.0001;
    ground.receiveShadow = true;
    scene.add(ground);
    model.scene.traverse(part => {
        if (part.isMesh) part.castShadow = true;
    });
    scene.add(light, model.scene);
    const lid = model.scene.getObjectByName('lid');
    const shell = model.scene.getObjectByName('lid_shell');
    shell.material.normalScale.set(0.3, 0.3);
    // The supplied ORM texture contains occlusion but the GLB does not assign it.
    shell.material.aoMap = shell.material.metalnessMap;
    shell.material.aoMapIntensity = 0.8;
    for (const map of [shell.material.map, shell.material.normalMap, shell.material.metalnessMap]) {
        map.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
    }
    matteDisplayBezel(shell);
    const screen = model.scene.getObjectByName('screen');
    picture.colorSpace = SRGBColorSpace;
    picture.anisotropy = Math.min(4, renderer.capabilities.getMaxAnisotropy());
    // The supplied blank screen has no UVs; map its flat X/Z surface to the screenshot.
    const geometry = screen.geometry;
    geometry.computeBoundingBox();
    const { min, max } = geometry.boundingBox;
    const positions = geometry.attributes.position;
    const uv = [];
    for (let index = 0; index < positions.count; index++) {
        uv.push((positions.getX(index) - min.x) / (max.x - min.x), (positions.getZ(index) - min.z) / (max.z - min.z));
    }
    geometry.setAttribute('uv', new Float32BufferAttribute(uv, 2));
    screen.material.dispose();
    screen.material = new MeshBasicMaterial({ map: picture, toneMapped: false });
    const camera = new PerspectiveCamera(32, 16 / 11, 0.01, 10);
    const target = new Vector3(0, 0.1, 0);
    const direction = new Vector3();
    let angle = 0;
    const paint = nextAngle => {
        angle = nextAngle;
        const width = device.clientWidth;
        const height = device.clientHeight;
        if (!width || !height) return;
        if (canvas.width !== Math.round(width * renderer.getPixelRatio()) || canvas.height !== Math.round(height * renderer.getPixelRatio())) {
            renderer.setSize(width, height, false);
        }
        camera.aspect = width / height;
        const distance = 0.22 / (Math.tan(camera.fov * Math.PI / 360) * camera.aspect);
        direction.set(0, 0.03 + 0.37 * angle / (-110 * Math.PI / 180), 1).normalize();
        camera.position.copy(direction).multiplyScalar(distance).add(target);
        camera.lookAt(target);
        camera.updateProjectionMatrix();
        lid.rotation.x = angle;
        renderer.render(scene, camera);
    };
    const size = new ResizeObserver(() => paint(angle));
    size.observe(device);
    return paint;
}

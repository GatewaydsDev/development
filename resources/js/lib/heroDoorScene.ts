import {
    ACESFilmicToneMapping,
    AmbientLight,
    BoxGeometry,
    CanvasTexture,
    CylinderGeometry,
    DirectionalLight,
    Fog,
    Group,
    MathUtils,
    Mesh,
    MeshBasicMaterial,
    MeshStandardMaterial,
    PCFSoftShadowMap,
    PerspectiveCamera,
    PlaneGeometry,
    PointLight,
    Scene,
    SRGBColorSpace,
    Vector3,
    WebGLRenderer,
    type BufferGeometry,
    type Material,
    type Object3D,
    type Texture,
} from 'three/src/Three.js';

/**
 * Swap the still image in HeroPresentation (`HERO_POSTER`).
 * To use a custom door model instead of the built geometry, load it after
 * `this.hinge` is created and parent it there:
 *
 *   import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js'
 *   new GLTFLoader().load('/models/door.glb', (gltf) => {
 *     gltf.scene.position.set(0.55, 0, 0)
 *     this.hinge.add(gltf.scene)
 *   })
 */
export type HeroPin = {
    id: 'vision' | 'lock' | 'frame';
    x: number;
    y: number;
    visible: boolean;
};

type HeroDoorSceneOptions = {
    canvas: HTMLCanvasElement;
    mobile: boolean;
    welcome: string;
    onPins: (pins: HeroPin[]) => void;
};

type MatrixColumn = {
    y: number;
    speed: number;
};

type MatrixRain = {
    canvas: HTMLCanvasElement;
    context: CanvasRenderingContext2D;
    texture: CanvasTexture;
    columns: MatrixColumn[];
    fontSize: number;
    lastPaint: number;
};

const MATRIX_GLYPHS = 'ｱｲｳｴｵｶｷｸｹｺｻｼｽｾｿﾀﾁﾂﾃﾄﾅﾆﾇﾈﾉﾊﾋﾌﾍﾎﾏﾐﾑﾒﾓﾔﾕﾖﾗﾘﾙﾚﾛﾜﾝ0123456789Z:.=*+-<>¦';

export class HeroDoorScene {
    private readonly renderer: WebGLRenderer;
    private readonly scene = new Scene();
    private readonly camera: PerspectiveCamera;
    private readonly hinge = new Group();
    private readonly lockRotor: Object3D;
    private readonly pins: Record<HeroPin['id'], Object3D>;
    private readonly rim: DirectionalLight;
    private readonly welcome: MeshBasicMaterial;
    private readonly welcomeSign: Mesh;
    private readonly matrix: MatrixRain;
    private readonly scratch = new Vector3();
    private readonly disposables: Array<BufferGeometry | Material | Texture> = [];
    private progress = 0;
    private pointerX = 0;
    private pointerY = 0;
    private width = 1;
    private height = 1;
    private framing = {
        startZ: 4.9,
        midZ: 2.7,
        endZ: -2.15,
        startY: 1.42,
        lookStartZ: 1.2,
        lookStartY: 1.28,
    };

    constructor(private readonly options: HeroDoorSceneOptions) {
        const { canvas, mobile } = options;
        this.renderer = new WebGLRenderer({
            canvas,
            antialias: !mobile,
            alpha: false,
            powerPreference: mobile ? 'low-power' : 'high-performance',
        });
        this.renderer.outputColorSpace = SRGBColorSpace;
        this.renderer.toneMapping = ACESFilmicToneMapping;
        this.renderer.toneMappingExposure = 1.05;
        this.renderer.setClearColor(0x0f172a, 1);
        this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, mobile ? 1.25 : 1.75));

        this.camera = new PerspectiveCamera(34, 1, 0.1, 40);
        this.scene.fog = new Fog(0x0f172a, 6, 16);
        this.scene.add(new AmbientLight(0xdbe4f0, 0.38));

        const key = new DirectionalLight(0xffffff, 2.4);
        key.position.set(3.2, 4.4, 4.2);
        this.scene.add(key);

        if (!mobile) {
            this.renderer.shadowMap.enabled = true;
            this.renderer.shadowMap.type = PCFSoftShadowMap;
            key.castShadow = true;
            key.shadow.mapSize.set(1024, 1024);
            const shadow = key.shadow.camera;
            shadow.near = 0.4;
            shadow.far = 14;
            shadow.left = -4;
            shadow.right = 4;
            shadow.top = 4;
            shadow.bottom = -4;
        }

        const interior = new PointLight(0xfff4e5, 18, 14);
        interior.position.set(0, 2.15, -3.4);
        this.scene.add(interior);

        this.rim = new DirectionalLight(0x10b981, 1.5);
        this.rim.position.set(-3.4, 2.2, 2.4);
        this.scene.add(this.rim);

        const welcome = this.addWelcome(options.welcome);
        this.welcome = welcome.material;
        this.welcomeSign = welcome.sign;
        this.addCorridor();
        this.matrix = this.addMatrixWall();
        this.addFrame();

        const door = this.mesh(new BoxGeometry(1.12, 2.28, 0.07), this.metal(0x334155, 0.86, 0.34));
        door.position.set(0.56, 1.2, 0);
        door.castShadow = true;
        this.hinge.add(door);

        const vision = this.mesh(new BoxGeometry(0.12, 0.78, 0.02), this.glass());
        vision.position.set(-0.28, 0.32, 0.045);
        door.add(vision);

        const lock = new Group();
        lock.position.set(0.46, 0.02, 0.05);
        const housing = this.mesh(new BoxGeometry(0.1, 0.16, 0.04), this.metal(0x10b981, 0.55, 0.28));
        lock.add(housing);
        this.lockRotor = this.mesh(new CylinderGeometry(0.028, 0.028, 0.03, 20), this.metal(0x0f172a, 0.4, 0.45));
        this.lockRotor.rotation.x = Math.PI / 2;
        this.lockRotor.position.z = 0.03;
        lock.add(this.lockRotor);
        door.add(lock);

        this.hinge.position.set(-0.56, 0, 0);
        this.scene.add(this.hinge);
        this.pins = { vision, lock, frame: this.scene.getObjectByName('frame-head') ?? door };

        this.resize();
    }

    setProgress(value: number) {
        this.progress = MathUtils.clamp(value, 0, 1);
    }

    setPointer(x: number, y: number) {
        this.pointerX = MathUtils.clamp(x, -1, 1);
        this.pointerY = MathUtils.clamp(y, -1, 1);
    }

    setWelcome(label: string) {
        const texture = this.welcome.map;

        if (!texture) {
            return;
        }

        paintWelcome(texture, label);
    }

    resize() {
        const parent = this.options.canvas.parentElement;
        const viewportWidth = Math.round(
            window.visualViewport?.width || document.documentElement.clientWidth || window.innerWidth,
        );
        const viewportHeight = Math.round(
            window.visualViewport?.height || document.documentElement.clientHeight || window.innerHeight,
        );
        this.width = Math.max(1, Math.min(Math.round(parent?.clientWidth || viewportWidth), viewportWidth));
        this.height = Math.max(1, Math.min(Math.round(parent?.clientHeight || viewportHeight), viewportHeight));
        this.camera.aspect = this.width / this.height;
        this.updateFraming();
        this.camera.updateProjectionMatrix();
        this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, this.options.mobile ? 1.25 : 1.75));
        this.renderer.setSize(this.width, this.height, false);
        this.options.canvas.style.width = '100%';
        this.options.canvas.style.height = '100%';
        this.fitWelcomeSign();
    }

    render(time: number) {
        const push = smooth(span(this.progress, 0, 0.35));
        const unlock = smooth(span(this.progress, 0.35, 0.5));
        const open = smooth(span(this.progress, 0.4, 0.7));
        const through = smooth(span(this.progress, 0.7, 1));
        const reveal = smooth(span(this.progress, 0.5, 1));
        const idle = Math.sin(time * 0.7) * 0.03;

        this.paintMatrix(time);
        this.welcome.opacity = open;
        this.hinge.rotation.y = open * 1.55;
        this.lockRotor.rotation.z = unlock * Math.PI * 0.55;
        this.rim.intensity = 1.15 + push * 0.7 + idle;
        this.rim.position.x = -3.4 + push * 2.2;

        const z = MathUtils.lerp(
            MathUtils.lerp(this.framing.startZ, this.framing.midZ, push),
            this.framing.endZ,
            through,
        );
        const y = this.framing.startY + idle * 0.4 + this.pointerY * 0.08;
        const lookZ = MathUtils.lerp(this.framing.lookStartZ, -7.15, reveal);
        const lookY = MathUtils.lerp(this.framing.lookStartY, 1.32, reveal);
        this.camera.position.set(this.pointerX * 0.18, y, z);
        this.camera.lookAt(this.pointerX * 0.08, lookY, lookZ);

        this.renderer.render(this.scene, this.camera);
        this.publishPins();
    }

    dispose() {
        this.disposables.forEach((item) => item.dispose());
        this.renderer.dispose();
    }

    private updateFraming() {
        const aspect = this.width / Math.max(this.height, 1);
        const portrait = aspect < 0.9;
        const compact = aspect < 1.2;
        const fov = portrait ? 46 : compact ? 40 : 34;
        const halfFov = Math.tan((fov * Math.PI) / 360);
        const fitDistance = Math.max(1.38 / halfFov, 1.46 / (halfFov * aspect)) + 0.7;

        this.camera.fov = fov;
        this.framing = {
            startZ: Math.max(fitDistance, portrait ? 5.15 : 4.7),
            midZ: Math.max(fitDistance - (portrait ? 1.9 : 2.15), 2.45),
            endZ: portrait ? -1.15 : -2.15,
            startY: portrait ? 1.12 : 1.42,
            lookStartZ: portrait ? 0.15 : 1.2,
            lookStartY: portrait ? 1.34 : 1.28,
        };
    }

    private publishPins() {
        const hidden = this.progress > 0.62;
        this.options.onPins(
            (Object.keys(this.pins) as HeroPin['id'][]).map((id) => {
                this.pins[id].getWorldPosition(this.scratch);
                this.scratch.project(this.camera);
                const behind = this.scratch.z > 1;

                return {
                    id,
                    x: (this.scratch.x * 0.5 + 0.5) * this.width,
                    y: (-this.scratch.y * 0.5 + 0.5) * this.height,
                    visible: !hidden && !behind && this.scratch.x > -1 && this.scratch.x < 1,
                };
            }),
        );
    }

    private addFrame() {
        const metal = this.metal(0x0f172a, 0.78, 0.4);
        const left = this.mesh(new BoxGeometry(0.12, 2.55, 0.16), metal);
        left.position.set(-1.18, 1.2, 0);
        const right = this.mesh(new BoxGeometry(0.14, 2.55, 0.18), metal);
        right.position.set(1.22, 1.2, 0);
        const head = this.mesh(new BoxGeometry(2.54, 0.14, 0.18), metal);
        head.name = 'frame-head';
        head.position.set(0.02, 2.48, 0);
        const sill = this.mesh(new BoxGeometry(2.54, 0.08, 0.22), this.metal(0x020617, 0.5, 0.6));
        sill.position.set(0.02, 0.02, 0.02);
        this.scene.add(left, right, head, sill);
    }

    private addCorridor() {
        const floor = this.mesh(new PlaneGeometry(4.2, 12), this.metal(0x1e293b, 0.2, 0.7));
        floor.rotation.x = -Math.PI / 2;
        floor.position.set(0, 0, -4.2);
        floor.receiveShadow = true;
        this.scene.add(floor);

        for (const side of [-1, 1]) {
            const wall = this.mesh(new PlaneGeometry(12, 2.8), this.metal(0x111827, 0.15, 0.8));
            wall.position.set(side * 1.7, 1.4, -4);
            wall.rotation.y = side * -Math.PI / 2;
            wall.receiveShadow = true;
            this.scene.add(wall);
        }

        const end = this.mesh(new PlaneGeometry(3.4, 2.8), this.metal(0x020805, 0.18, 0.72));
        end.position.set(0, 1.4, -7.35);
        this.scene.add(end);

        [1.6, 3.4, 5.4].forEach((distance, index) => {
            const panel = this.mesh(
                new PlaneGeometry(1.3, 0.08),
                new MeshStandardMaterial({
                    color: 0x10b981,
                    emissive: 0x10b981,
                    emissiveIntensity: 0.8 - index * 0.2,
                    roughness: 0.4,
                }),
            );
            this.disposables.push(panel.material);
            panel.position.set(0, 2.35, -distance);
            this.scene.add(panel);
        });
    }

    private addWelcome(label: string) {
        const texture = welcomeTexture(label);
        this.disposables.push(texture);
        const material = new MeshBasicMaterial({
            map: texture,
            transparent: true,
            opacity: 0,
            depthWrite: false,
        });
        this.disposables.push(material);
        const sign = this.mesh(new PlaneGeometry(1, 0.25), material);
        sign.position.set(0, 1.32, -7.28);
        this.scene.add(sign);

        return { material, sign };
    }

    private fitWelcomeSign() {
        const wide = this.width / Math.max(this.height, 1) < 0.9 ? 2.35 : 3.05;
        this.welcomeSign.scale.set(wide, wide, 1);
    }

    private addMatrixWall(): MatrixRain {
        const rain = createMatrixRain(this.options.mobile);
        this.disposables.push(rain.texture);
        const material = new MeshBasicMaterial({
            map: rain.texture,
            toneMapped: false,
        });
        this.disposables.push(material);
        const wall = this.mesh(new PlaneGeometry(3.36, 2.76), material);
        wall.position.set(0, 1.4, -7.3);
        this.scene.add(wall);
        paintMatrixRain(rain, 0);

        return rain;
    }

    private paintMatrix(time: number) {
        const interval = this.options.mobile ? 1 / 18 : 1 / 28;

        if (time - this.matrix.lastPaint < interval) {
            return;
        }

        paintMatrixRain(this.matrix, time);
    }

    private metal(color: number, metalness: number, roughness: number) {
        const material = new MeshStandardMaterial({ color, metalness, roughness });
        this.disposables.push(material);

        return material;
    }

    private glass() {
        const material = new MeshStandardMaterial({
            color: 0xe2e8f0,
            metalness: 0.05,
            roughness: 0.06,
            transparent: true,
            opacity: 0.55,
            emissive: 0x10b981,
            emissiveIntensity: 0.12,
        });
        this.disposables.push(material);

        return material;
    }

    private mesh(geometry: BufferGeometry, material: Material) {
        this.disposables.push(geometry);

        return new Mesh(geometry, material);
    }
}

function welcomeTexture(label: string) {
    const canvas = document.createElement('canvas');
    canvas.width = 1536;
    canvas.height = 384;
    const texture = new CanvasTexture(canvas);
    texture.colorSpace = SRGBColorSpace;
    paintWelcome(texture, label);

    return texture;
}

function paintWelcome(texture: CanvasTexture, label: string) {
    const canvas = texture.image as HTMLCanvasElement;
    const context = canvas.getContext('2d');

    if (!context) {
        return;
    }

    const family = 'Figtree, ui-sans-serif, system-ui, sans-serif';
    context.font = `600 86px ${family}`;
    const measured = context.measureText(label).width;
    const size = measured > 1400 ? Math.floor((86 * 1400) / measured) : 86;
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.font = `600 ${size}px ${family}`;
    context.textAlign = 'center';
    context.textBaseline = 'middle';
    context.shadowColor = 'rgba(2, 8, 6, 0.95)';
    context.shadowBlur = 22;
    context.fillStyle = '#F8FAFC';
    context.fillText(label, canvas.width / 2, 168);
    context.shadowBlur = 0;
    context.fillStyle = '#10B981';
    const rule = Math.min(460, Math.max(160, measured * 0.28));
    context.fillRect((canvas.width - rule) / 2, 250, rule, 6);
    texture.needsUpdate = true;
}

function createMatrixRain(mobile: boolean): MatrixRain {
    const canvas = document.createElement('canvas');
    canvas.width = mobile ? 512 : 1024;
    canvas.height = mobile ? 384 : 768;
    const context = canvas.getContext('2d');
    const texture = new CanvasTexture(canvas);
    texture.colorSpace = SRGBColorSpace;

    if (!context) {
        return {
            canvas,
            context: {
                fillStyle: '',
                font: '',
                textAlign: 'center',
                textBaseline: 'top',
                fillRect() {},
                fillText() {},
            } as unknown as CanvasRenderingContext2D,
            texture,
            columns: [],
            fontSize: mobile ? 13 : 16,
            lastPaint: 0,
        };
    }

    const fontSize = mobile ? 13 : 16;
    const columns = Array.from({ length: Math.ceil(canvas.width / fontSize) }, () => ({
        y: Math.random() * canvas.height,
        speed: 0.7 + Math.random() * 1.35,
    }));

    context.fillStyle = '#020805';
    context.fillRect(0, 0, canvas.width, canvas.height);

    return {
        canvas,
        context,
        texture,
        columns,
        fontSize,
        lastPaint: 0,
    };
}

function paintMatrixRain(rain: MatrixRain, time: number) {
    const { canvas, context, columns, fontSize } = rain;
    const step = rain.lastPaint === 0 ? 1 : Math.min(2.4, (time - rain.lastPaint) * 28);
    rain.lastPaint = time;

    context.fillStyle = 'rgba(2, 8, 5, 0.12)';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.font = `600 ${fontSize}px ui-monospace, SFMono-Regular, Menlo, monospace`;
    context.textAlign = 'center';
    context.textBaseline = 'top';

    columns.forEach((column, index) => {
        const x = index * fontSize + fontSize / 2;
        const headY = column.y;

        for (let trail = 11; trail >= 0; trail -= 1) {
            const y = headY - trail * fontSize;

            if (y < -fontSize || y > canvas.height) {
                continue;
            }

            const glyph = MATRIX_GLYPHS[(index * 13 + trail * 5 + Math.floor(headY + time * 8)) % MATRIX_GLYPHS.length] ?? '0';
            context.fillStyle = trail === 0 ? '#E8FFF2' : trail < 3 ? '#4ADE80' : trail < 7 ? '#16A34A' : '#166534';
            context.fillText(glyph, x, y);
        }

        column.y += column.speed * fontSize * 0.38 * step;

        if (column.y > canvas.height + fontSize * 12) {
            column.y = -Math.random() * canvas.height * 0.4;
            column.speed = 0.7 + Math.random() * 1.35;
        }
    });

    rain.texture.needsUpdate = true;
}

function span(value: number, start: number, end: number) {
    return MathUtils.clamp((value - start) / (end - start), 0, 1);
}

function smooth(value: number) {
    return value * value * (3 - 2 * value);
}

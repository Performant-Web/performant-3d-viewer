/**
 * Builds the model for tests/e2e/mobile-budget.spec.ts (#28): a GLB of 5–10 MB, the size SPEC §8 budgets for,
 * made here at test time so no large binary is committed and no dependency is added.
 *
 * - a 2048 × 2048 base-colour texture (PNG, with enough noise that it doesn't compress away);
 * - a rippled sheet of 317 × 317 quads: 200,978 triangles, with positions, normals, UVs and 32-bit indices.
 *
 * Usage: node build-mobile-fixture.mjs <output.glb>, or import { buildMobileFixture }.
 */
import { writeFileSync } from 'node:fs';
import { deflateSync } from 'node:zlib';

const QUADS = 317;
const TEXTURE = 2048;

// A small seeded generator, so every run builds the same bytes.
function random( seed ) {
	let state = seed >>> 0;
	return () => {
		state = ( Math.imul( state, 1664525 ) + 1013904223 ) >>> 0;
		return state >>> 24;
	};
}

const CRC_TABLE = Array.from( { length: 256 }, ( _, n ) => {
	let c = n;
	for ( let k = 0; k < 8; k++ ) {
		c = c & 1 ? 0xedb88320 ^ ( c >>> 1 ) : c >>> 1;
	}
	return c >>> 0;
} );

function crc32( bytes ) {
	let c = 0xffffffff;
	for ( const byte of bytes ) {
		c = CRC_TABLE[ ( c ^ byte ) & 0xff ] ^ ( c >>> 8 );
	}
	return ( c ^ 0xffffffff ) >>> 0;
}

function pngChunk( type, data ) {
	const head = Buffer.alloc( 8 );
	head.writeUInt32BE( data.length, 0 );
	head.write( type, 4, 'ascii' );
	const crc = Buffer.alloc( 4 );
	crc.writeUInt32BE( crc32( Buffer.concat( [ head.subarray( 4 ), data ] ) ), 0 );
	return Buffer.concat( [ head, data, crc ] );
}

/** An RGB PNG: a checkerboard of warm and cool squares with per-pixel noise. */
export function buildTexture( size = TEXTURE ) {
	const next = random( 28 );
	const row = 1 + size * 3;
	const raw = Buffer.alloc( row * size );
	for ( let y = 0; y < size; y++ ) {
		raw[ y * row ] = 0; // Filter: none.
		for ( let x = 0; x < size; x++ ) {
			const warm = ( ( x >> 7 ) + ( y >> 7 ) ) & 1;
			const noise = next() & 0x0f;
			const at = y * row + 1 + x * 3;
			raw[ at ] = ( warm ? 180 : 40 ) + noise;
			raw[ at + 1 ] = 90 + noise;
			raw[ at + 2 ] = ( warm ? 40 : 180 ) + noise;
		}
	}
	const header = Buffer.alloc( 13 );
	header.writeUInt32BE( size, 0 );
	header.writeUInt32BE( size, 4 );
	header.set( [ 8, 2, 0, 0, 0 ], 8 ); // 8-bit, RGB, deflate, no filter method, not interlaced.
	return Buffer.concat( [
		Buffer.from( [ 0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a ] ),
		pngChunk( 'IHDR', header ),
		pngChunk( 'IDAT', deflateSync( raw, { level: 6 } ) ),
		pngChunk( 'IEND', Buffer.alloc( 0 ) ),
	] );
}

/** A rippled sheet in the XY plane, one unit across, facing +Z. */
export function buildMesh( quads = QUADS ) {
	const side = quads + 1;
	const count = side * side;
	const positions = new Float32Array( count * 3 );
	const normals = new Float32Array( count * 3 );
	const uvs = new Float32Array( count * 2 );
	const height = ( u, v ) => 0.04 * Math.sin( u * 18 ) * Math.cos( v * 14 );
	for ( let j = 0; j < side; j++ ) {
		for ( let i = 0; i < side; i++ ) {
			const n = j * side + i;
			const u = i / quads;
			const v = j / quads;
			const dx = ( height( u + 0.001, v ) - height( u - 0.001, v ) ) / 0.002;
			const dy = ( height( u, v + 0.001 ) - height( u, v - 0.001 ) ) / 0.002;
			const length = Math.hypot( dx, dy, 1 );
			positions.set( [ u - 0.5, v - 0.5, height( u, v ) ], n * 3 );
			normals.set( [ -dx / length, -dy / length, 1 / length ], n * 3 );
			uvs.set( [ u, 1 - v ], n * 2 );
		}
	}
	const indices = new Uint32Array( quads * quads * 6 );
	let at = 0;
	for ( let j = 0; j < quads; j++ ) {
		for ( let i = 0; i < quads; i++ ) {
			const a = j * side + i;
			indices.set( [ a, a + 1, a + side, a + 1, a + side + 1, a + side ], at );
			at += 6;
		}
	}
	return { positions, normals, uvs, indices, count, triangles: indices.length / 3 };
}

const pad4 = ( buffer, fill ) => ( buffer.length % 4 ? Buffer.concat( [ buffer, Buffer.alloc( 4 - ( buffer.length % 4 ), fill ) ] ) : buffer );

/** The whole GLB, as a Buffer, and what's in it. */
export function buildMobileFixture() {
	const mesh = buildMesh();
	const texture = buildTexture();
	const parts = [ mesh.positions, mesh.normals, mesh.uvs, mesh.indices ].map( ( array ) => Buffer.from( array.buffer ) );
	parts.push( texture );
	const views = [];
	let offset = 0;
	for ( const part of parts ) {
		views.push( { buffer: 0, byteOffset: offset, byteLength: part.length } );
		offset += part.length + ( ( 4 - ( part.length % 4 ) ) % 4 );
	}
	views[ 0 ].target = views[ 1 ].target = views[ 2 ].target = 34962; // ARRAY_BUFFER
	views[ 3 ].target = 34963; // ELEMENT_ARRAY_BUFFER
	const bin = pad4( Buffer.concat( parts.map( ( part ) => pad4( part, 0 ) ) ), 0 );
	const gltf = {
		asset: { version: '2.0', generator: 'performant-3d-viewer tests/e2e/utils/build-mobile-fixture.mjs' },
		scene: 0,
		scenes: [ { nodes: [ 0 ] } ],
		nodes: [ { mesh: 0 } ],
		meshes: [ { primitives: [ { attributes: { POSITION: 0, NORMAL: 1, TEXCOORD_0: 2 }, indices: 3, material: 0 } ] } ],
		materials: [ { pbrMetallicRoughness: { baseColorTexture: { index: 0 }, metallicFactor: 0, roughnessFactor: 0.8 }, doubleSided: true } ],
		textures: [ { source: 0, sampler: 0 } ],
		samplers: [ { magFilter: 9729, minFilter: 9987 } ],
		images: [ { bufferView: 4, mimeType: 'image/png' } ],
		accessors: [
			{ bufferView: 0, componentType: 5126, count: mesh.count, type: 'VEC3', min: [ -0.5, -0.5, -0.04 ], max: [ 0.5, 0.5, 0.04 ] },
			{ bufferView: 1, componentType: 5126, count: mesh.count, type: 'VEC3' },
			{ bufferView: 2, componentType: 5126, count: mesh.count, type: 'VEC2' },
			{ bufferView: 3, componentType: 5125, count: mesh.indices.length, type: 'SCALAR' },
		],
		bufferViews: views,
		buffers: [ { byteLength: bin.length } ],
	};
	const json = pad4( Buffer.from( JSON.stringify( gltf ) ), 0x20 );
	const chunk = ( type, data ) => {
		const head = Buffer.alloc( 8 );
		head.writeUInt32LE( data.length, 0 );
		head.writeUInt32LE( type, 4 );
		return Buffer.concat( [ head, data ] );
	};
	const body = Buffer.concat( [ chunk( 0x4e4f534a, json ), chunk( 0x004e4942, bin ) ] ); // 'JSON', 'BIN\0'
	const header = Buffer.alloc( 12 );
	header.writeUInt32LE( 0x46546c67, 0 ); // 'glTF'
	header.writeUInt32LE( 2, 4 );
	header.writeUInt32LE( 12 + body.length, 8 );
	return { glb: Buffer.concat( [ header, body ] ), triangles: mesh.triangles, textureBytes: texture.length };
}

if ( process.argv[ 1 ] && import.meta.url === new URL( `file://${ process.argv[ 1 ] }` ).href ) {
	const { glb, triangles, textureBytes } = buildMobileFixture();
	writeFileSync( process.argv[ 2 ] || 'mobile-budget.glb', glb );
	process.stdout.write( `${ glb.length } bytes, ${ triangles } triangles, texture ${ textureBytes } bytes\n` );
}

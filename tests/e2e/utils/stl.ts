// A binary STL of a unit cube, built in memory so no model file is added for it (#126):
// an 80-byte header, the triangle count, then 12 triangles of 50 bytes each (a normal, three
// vertices, an attribute word). The normals are zero; the plugin computes them (SPEC §7, STL).
const FACES = [
	// Two triangles per side, as corner indices into CORNERS.
	[ 0, 2, 1 ], [ 0, 3, 2 ], // z = 0
	[ 4, 5, 6 ], [ 4, 6, 7 ], // z = 1
	[ 0, 1, 5 ], [ 0, 5, 4 ], // y = 0
	[ 3, 7, 6 ], [ 3, 6, 2 ], // y = 1
	[ 0, 4, 7 ], [ 0, 7, 3 ], // x = 0
	[ 1, 2, 6 ], [ 1, 6, 5 ], // x = 1
];
const CORNERS = [
	[ 0, 0, 0 ], [ 1, 0, 0 ], [ 1, 1, 0 ], [ 0, 1, 0 ],
	[ 0, 0, 1 ], [ 1, 0, 1 ], [ 1, 1, 1 ], [ 0, 1, 1 ],
];

export function cubeStl(): Buffer {
	const stl = Buffer.alloc( 84 + FACES.length * 50 );
	stl.write( 'perf3d e2e unit cube', 0, 'ascii' );
	stl.writeUInt32LE( FACES.length, 80 );
	FACES.forEach( ( face, i ) => {
		const offset = 84 + i * 50 + 12; // After the zero normal.
		face.forEach( ( corner, v ) => {
			CORNERS[ corner ].forEach( ( value, axis ) => stl.writeFloatLE( value, offset + v * 12 + axis * 4 ) );
		} );
	} );
	return stl;
}

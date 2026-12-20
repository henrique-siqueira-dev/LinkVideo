import { randomUUID } from 'node:crypto'
import { createServer } from 'node:http'

const PUBLIC_URL = process.env.PUBLIC_URL
const PART_SIZE = 64 * 1024
const thumbnail = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
    'base64',
)

const videos = new Map()
const sessions = new Map()
const control = { failPart: null, puts: [] }

const remoteOnly = ['Zona de Perigo', 'Barco Fantasma'].map((title, index) => ({
    id: randomUUID(),
    title,
    status: 'ready',
    originalFilename: `remoto-${index + 1}.mp4`,
    storageBytes: (index + 1) * 1073741824,
    durationSec: 3600 * (index + 1),
    width: 720,
    height: 1280,
    createdAt: `2026-12-0${index + 1}T12:00:00.000Z`,
    content: Buffer.alloc(0),
}))
for (const video of remoteOnly) videos.set(video.id, video)

const read = async (request) => {
    const chunks = []
    for await (const chunk of request) chunks.push(chunk)
    return Buffer.concat(chunks)
}
const publicFields = ({ content, ...fields }) => fields
const signed = (session, numbers) =>
    numbers.map((partNumber) => ({
        partNumber,
        size: Math.min(PART_SIZE, session.size - (partNumber - 1) * PART_SIZE),
        url: `${PUBLIC_URL}/r2/${session.id}/${partNumber}`,
    }))

const routes = [
    ['GET', /^\/streaming\/contract$/, () => ({ active: true, usage: { usedBytes: 3221225472, capBytes: 107374182400, videoCount: videos.size, openUploads: 0 } })],
    ['GET', /^\/streaming\/videos$/, (_, __, query) => ({
        items: query.get('page') === '1' ? [...videos.values()].filter((video) => video.status === 'ready').map(publicFields) : [],
    })],
    ['POST', /^\/streaming\/videos$/, (_, body) => {
        const video = { id: randomUUID(), title: body.title, status: 'uploading', storageBytes: body.sizeBytes, content: null }
        videos.set(video.id, video)
        return publicFields(video)
    }],
    ['GET', /^\/streaming\/videos\/([^/]+)$/, ([id]) => {
        const video = videos.get(id)
        if (!video) return null
        const answer = publicFields(video)
        if (video.status === 'processing' && ++video.polls > 1) video.status = 'ready'
        return answer
    }],
    ['PATCH', /^\/streaming\/videos\/([^/]+)$/, ([id], body) => publicFields(Object.assign(videos.get(id), body))],
    ['DELETE', /^\/streaming\/videos\/([^/]+)$/, ([id]) => (videos.delete(id) ? {} : null)],
    ['POST', /^\/streaming\/videos\/([^/]+)\/uploads$/, ([videoId], body) => {
        const session = { id: randomUUID(), videoId, size: body.sizeBytes, parts: new Map() }
        session.partCount = Math.ceil(session.size / PART_SIZE)
        sessions.set(session.id, session)
        return {
            session: { id: session.id, partSize: PART_SIZE, partCount: session.partCount },
            parts: signed(session, [1, 2]),
            expiresIn: 7200,
        }
    }],
    ['POST', /^\/streaming\/uploads\/([^/]+)\/parts$/, ([id], body) => ({ parts: signed(sessions.get(id), body.partNumbers), expiresIn: 7200 })],
    ['POST', /^\/streaming\/uploads\/([^/]+)\/complete$/, ([id]) => {
        const { videoId, size, partCount, parts } = sessions.get(id)
        const content = Buffer.concat(Array.from({ length: partCount }, (_, index) => parts.get(index + 1) ?? Buffer.alloc(0)))
        if (content.length !== size) return null
        Object.assign(videos.get(videoId), { status: 'processing', polls: 0, content })
        return { video: { id: videoId, status: 'processing' } }
    }],
    ['POST', /^\/streaming\/uploads\/([^/]+)\/abort$/, ([id]) => (sessions.delete(id) ? {} : null)],
    ['POST', /^\/streaming\/videos\/([^/]+)\/playback$/, ([id]) => ({
        url: `${PUBLIC_URL}/cdn/${id}.mp4`,
        thumbnailUrl: 'http://noxem:9000/thumb.png',
        expiresAt: new Date(Date.now() + 7200000).toISOString(),
        durationSec: 12,
    })],
]

createServer(async (request, response) => {
    const url = new URL(request.url, PUBLIC_URL)
    const body = await read(request)
    const json = (status, data) => {
        response.writeHead(status, { 'Content-Type': 'application/json' })
        response.end(JSON.stringify(data))
    }

    if (url.pathname === '/controle') {
        if (request.method === 'POST') Object.assign(control, { puts: [] }, JSON.parse(body))
        return json(200, { ...control, videos: [...videos.values()].map(publicFields) })
    }
    if (url.pathname === '/thumb.png') {
        response.writeHead(200, { 'Content-Type': 'image/png' })
        return response.end(thumbnail)
    }
    if (url.pathname.startsWith('/r2/')) {
        response.setHeader('Access-Control-Allow-Origin', '*')
        response.setHeader('Access-Control-Allow-Methods', 'PUT')
        if (request.method === 'OPTIONS') return response.writeHead(204).end()
        const [, , sessionId, number] = url.pathname.split('/')
        control.puts.push({ part: Number(number), authorization: request.headers.authorization ?? null })
        if (Number(number) === control.failPart) return response.writeHead(500).end()
        sessions.get(sessionId).parts.set(Number(number), body)
        return response.writeHead(200).end()
    }
    if (url.pathname.startsWith('/cdn/')) {
        const content = videos.get(url.pathname.slice(5, -4))?.content
        if (!content) return response.writeHead(404).end()
        const [, from = '0', to = ''] = /bytes=(\d+)-(\d*)/.exec(request.headers.range ?? '') ?? []
        const end = to ? Number(to) : content.length - 1
        response.writeHead(206, {
            'Content-Type': 'video/mp4',
            'Accept-Ranges': 'bytes',
            'Content-Range': `bytes ${from}-${end}/${content.length}`,
        })
        return response.end(content.subarray(Number(from), end + 1))
    }

    if (request.headers.authorization !== 'Bearer INSECURE-e2e') return json(401, { success: false })
    const path = url.pathname.replace(/^\/api/, '')
    for (const [method, pattern, handler] of routes) {
        const match = request.method === method && pattern.exec(path)
        if (!match) continue
        const data = handler(match.slice(1), body.length ? JSON.parse(body) : {}, url.searchParams)
        return data ? json(200, { success: true, data }) : json(404, { success: false, message: 'não encontrado' })
    }
    json(404, { success: false })
}).listen(9000)

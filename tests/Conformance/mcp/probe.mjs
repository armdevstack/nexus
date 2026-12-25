// Connects the official MCP client to a server command over stdio, lists its tools and calls
// each call named in the JSON file given, printing what the client took, as JSON.
import { Client } from '@modelcontextprotocol/sdk/client/index.js';
import { StdioClientTransport } from '@modelcontextprotocol/sdk/client/stdio.js';
import { readFileSync } from 'node:fs';

const [command, argsJson, callsFile] = process.argv.slice(2);
const transport = new StdioClientTransport({ command, args: JSON.parse(argsJson), stderr: 'pipe' });
const client = new Client({ name: 'nexus-conformance', version: '1.0.0' });
await client.connect(transport);
const report = {
    protocolVersion: transport.protocolVersion ?? null,
    server: client.getServerVersion(),
    capabilities: client.getServerCapabilities(),
    instructions: client.getInstructions(),
    ping: await client.ping(),
    tools: (await client.listTools()).tools,
    calls: [],
};
for (const call of JSON.parse(readFileSync(callsFile, 'utf8'))) {
    try {
        report.calls.push(await client.callTool(call));
    } catch (error) {
        report.calls.push({ thrown: { code: error.code ?? null, message: error.message } });
    }
}
await client.close();
console.log(JSON.stringify(report));

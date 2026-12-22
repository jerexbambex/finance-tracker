Penniepal's AI assistant answers questions about the user's money ("How much did I spend on food last month?"), and can add transactions and budgets once the user approves them.

Chatting takes two sets of endpoints:

- **`/api/v1/chats`** opens a chat: which one to show, its messages so far, and where to send new ones.
- **`/converse/assistant/mobile`** sends messages and streams the answers back. It speaks the [AG-UI](https://docs.ag-ui.com) protocol, the same one the web chat uses. It takes the same bearer token as the rest of the API; the URL has no `/api/v1` prefix.

Chats from the app and from the website are kept apart: each lists only its own.

## The flow

1. `GET /chats/current` when the chat screen opens. Show `chat.messages`, and keep `chat.threadId` and `chat.offset`.
2. To send, `POST` the message to `chat.endpoint`. It answers `202` straight away; the answer is written in the background.
3. Read the answer as it's written from `chat.streamEndpoint`, with `:thread` replaced by the thread id, from the last `offset` you have.

### GET /chats/current

The chat to continue: the latest one, or a new, empty one when the user hasn't written for 3 hours. Every message sends the chat's history to the AI, so old chats are left behind rather than growing forever.

```json response 200
{
  "success": true,
  "data": {
    "chat": {
      "threadId": "01a25677-9fe9-71fb-8dd7-8936324e8a22",
      "offset": 14,
      "endpoint": "/converse/assistant/mobile",
      "streamEndpoint": "/converse/assistant/mobile/:thread/stream",
      "messages": [
        { "id": "01a25677-9ff6-…", "role": "user", "content": "How much on food?", "createdAt": "2026-12-08T16:23:30+00:00" },
        {
          "id": "01a25677-a003-…", "role": "assistant", "content": "You spent ₦4,500 on food.", "createdAt": "2026-12-08T16:23:30+00:00",
          "parts": [{ "type": "text", "text": "You spent ₦4,500 on food." }]
        }
      ],
      "interrupts": [],
      "capabilities": { "streaming": true, "approvals": true, "retry": true },
      "attachments": { "maxFiles": 0, "maxBytes": 10485760, "mimeTypes": ["image/jpeg", "…"] }
    },
    "allowance": { "plan": "Free", "used": 1, "limit": 30 }
  }
}
```

- **`messages`** are the latest messages, oldest first. Assistant messages are Markdown; `parts` splits them into text, tool calls and reasoning.
- **`offset`** is how far through the chat's event stream these messages go. Stream from here to get anything newer.
- **`interrupts`** lists actions waiting for the user's approval (see [Approvals](#approvals)).
- **`allowance`** is the plan's messages this month. `limit` is `null` when unlimited. It's counted per account, so every device and the website share it. Approving or rejecting a change doesn't use a message, and a message that fails is given back.
- **`attachments.maxFiles`** is `0`: files can't be sent to the assistant. To bring in a statement, use [Statement import](/docs/api/statements).

### POST /chats

Starts a new, empty chat. Answers `201` with the same body as `GET /chats/current`.

### GET /chats

The user's chats from the app, newest first (at most 50). Titles come from each chat's first question.

```json response 200
{
  "success": true,
  "data": [
    { "id": "01a25677-9fe9-71fb-8dd7-8936324e8a22", "title": "How much on food?", "lastAt": "2026-12-08 16:23:30" }
  ]
}
```

### GET /chats/{id}

Reopens a past chat. Same body as `GET /chats/current`; `404` if it isn't one of the user's chats.

## Sending a message

`POST /converse/assistant/mobile`

```request POST https://penniepal.com/converse/assistant/mobile
{
  "threadId": "01a25677-9fe9-71fb-8dd7-8936324e8a22",
  "messages": [
    { "id": "6c1f6d0e-1b8e-4b8a-9d3a-2f0c7e4b5a91", "role": "user", "content": "How much on food?" }
  ]
}
```

Give each message a new `id` (a UUID). Sending the same `id` twice answers `409` and nothing is sent again, so retrying after a dropped connection is safe.

```json response 202
{ "threadId": "01a25677-9fe9-…", "runId": "01a25677-9ff2-…", "offset": 0 }
```

| Status | Meaning |
|---|---|
| `202` | Accepted. Stream from `offset` to read the answer |
| `409` | Already sent, or the assistant is still answering the last message. The body has the `offset` to stream from |
| `422` | Not a valid message |

A message over 2,000 characters, or one past the plan's allowance, is still accepted, but the assistant answers with why instead of calling the AI. That reply links to `/settings/billing`: open the app's plans screen for it.

On a plan that counts messages, every one of them can be sent: the month's AI allowance (which [PDF reads](/docs/api/statements) and [receipt scans](/docs/api/receipts) spend too) doesn't stop the assistant, only the message count does. On a plan with unlimited messages, the allowance does: once it's used up, the assistant says so instead. Either way, when AI is paused for everyone until next month, it says that.

To stop an answer part way, `POST /converse/assistant/mobile/{threadId}/runs/{runId}/cancel`.

## Streaming the answer

`GET /converse/assistant/mobile/{threadId}/stream?offset=14`

Server-sent events. Each event has an `id` (its offset) and a JSON `data` line. On reconnecting, send the last `id` you read in the `Last-Event-ID` header, or as `offset`.

```text response 200 Event stream
id: 4
data: {"type":"RUN_STARTED","threadId":"01a25677-…","runId":"01a25677-…"}

id: 6
data: {"type":"TEXT_MESSAGE_START","messageId":"01m9b7f8…","role":"assistant"}

id: 7
data: {"type":"TEXT_MESSAGE_CONTENT","messageId":"01m9b7f8…","delta":"You spent"}

id: 8
data: {"type":"TEXT_MESSAGE_CONTENT","messageId":"01m9b7f8…","delta":" ₦4,500 on food."}

id: 12
data: {"type":"TEXT_MESSAGE_END","messageId":"01m9b7f8…"}

id: 14
data: {"type":"RUN_FINISHED","threadId":"01a25677-…","runId":"01a25677-…","messageId":"01a25677-a003-…"}

event: converse-stream-end
data: {"reason":"up-to-date","offset":14,"live":false}
```

| Event `type` | What to do |
|---|---|
| `TEXT_MESSAGE_START` / `_CONTENT` / `_END` | Add each `delta` to the message with that `messageId` |
| `TOOL_CALL_START` / `_ARGS` / `_END` / `_RESULT` | The assistant is looking something up; show a "checking…" line if you like |
| `RUN_FINISHED` | The answer is complete. When `outcome.type` is `interrupt`, it's waiting for the approvals in `outcome.interrupts` |
| `RUN_ERROR` | The answer failed; show `message` |

The stream ends with a `converse-stream-end` event. When `live` is `true` the answer is still being written, so open the stream again from its `offset`. Your own message comes back on the stream too, with `clientMessageId` set to the `id` you sent.

Ignore event types you don't know; new ones may be added.

## Approvals

The assistant never adds a transaction or budget on its own. It asks first, and the chat's `interrupts` (or the `RUN_FINISHED` event's `outcome.interrupts`) list what it wants to do, with the details in `metadata.input`:

```json object Interrupt
{
  "id": "toolu_01A…",
  "reason": "approval_required",
  "metadata": {
    "kind": "approval",
    "toolName": "AddTransaction",
    "input": { "account_id": "c0b1…", "amount": 4500, "description": "Shoprite", "type": "expense" }
  }
}
```

Show it with Approve and Reject buttons, then post the decision to the same send endpoint:

```request POST https://penniepal.com/converse/assistant/mobile Approve or reject
{
  "threadId": "01a25677-9fe9-…",
  "resume": [
    { "interruptId": "toolu_01A…", "status": "resolved", "payload": { "approved": true } }
  ]
}
```

Use `"approved": false` to reject. Answer every open interrupt in one request, or it answers `409` with the ones still open. Then stream as usual: the assistant carries on from there.

Answering doesn't use one of the plan's messages, so it works with none left, and on a plan that counts messages a used-up AI allowance doesn't stop it either. On a plan with unlimited messages, if the month's AI allowance is used up, the assistant says so instead, and the approval stays open (so it does when AI is paused for everyone).

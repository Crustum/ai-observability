# CakePHP AiObservability Plugin

The **AiObservability** plugin records and displays the AI operations performed by CakePHP applications using the `crustum/cakephp-ai` plugin.

It listens to supported `Crustum\Ai` SDK events and builds a trace of each agent run with its model steps, tool calls, streaming lifecycle, token usage, latency, errors, and provider failover information, with no changes to existing SDK calls. The dashboard shows which agent, provider, and model handled each request, the recorded prompts and responses, tool arguments and results, token usage with estimated cost, durations, and streaming, approval, and failover events, sliced by user and application feature.

AiObservability also records standalone embeddings, reranking, image, audio, and transcription operations as their own traces, and it never captures hidden model reasoning. Recorder failures are isolated so a persistence problem can never interrupt or replace an AI response.

## Requirements

* PHP 8.4+
* `crustum/cakephp-ai`
* `crustum/cakephp-queue`

See [Versions.md](docs/Versions.md) for the supported CakePHP versions.

## Documentation

For documentation, as well as tutorials, see the [docs](docs/index.md) directory of this repository.

## License

Licensed under the [MIT](http://www.opensource.org/licenses/mit-license.php) License. Redistributions of the source code included in this repository must retain the copyright notice found in each file.

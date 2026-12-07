
import os
import json
import pandas as pd

from pathlib import Path
from dotenv import load_dotenv
from openai import OpenAI

# =====================================================
# 1. CONFIGURATION
# =====================================================

load_dotenv()

API_KEY = os.getenv("OPENAI_API_KEY")

if not API_KEY:
    raise ValueError("OPENAI_API_KEY is missing from .env")

client = OpenAI(api_key=API_KEY)

MODEL = "gpt-4.1-mini"

INPUT_FILE = Path("dataset/project_forum_comments.csv")

OUTPUT_DIR = Path("output")
OUTPUT_DIR.mkdir(exist_ok=True)

OUTPUT_JSON = OUTPUT_DIR / "project_feedback_report.json"
OUTPUT_CSV = OUTPUT_DIR / "project_feedback_report.csv"
OUTPUT_TXT = OUTPUT_DIR / "project_feedback_report.txt"


# =====================================================
# 2. AI OUTPUT SCHEMA
# =====================================================

REPORT_SCHEMA = {
    "type": "object",
    "properties": {
        "project_title": {
            "type": "string"
        },
        "overall_summary": {
            "type": "string"
        },
        "overall_sentiment": {
            "type": "string",
            "enum": ["Positive", "Negative", "Neutral", "Mixed"]
        },
        "sentiment_explanation": {
            "type": "string"
        },
        "main_concerns": {
            "type": "array",
            "items": {"type": "string"}
        },
        "public_suggestions": {
            "type": "array",
            "items": {"type": "string"}
        },
        "positive_feedback": {
            "type": "array",
            "items": {"type": "string"}
        },
        "frequently_discussed_topics": {
            "type": "array",
            "items": {"type": "string"}
        },
        "questions_raised": {
            "type": "array",
            "items": {"type": "string"}
        },
        "recommended_actions": {
            "type": "array",
            "items": {"type": "string"}
        },
        "public_feedback_assessment": {
            "type": "string"
        }
    },
    "required": [
        "project_title",
        "overall_summary",
        "overall_sentiment",
        "sentiment_explanation",
        "main_concerns",
        "public_suggestions",
        "positive_feedback",
        "frequently_discussed_topics",
        "questions_raised",
        "recommended_actions",
        "public_feedback_assessment"
    ],
    "additionalProperties": False
}


# =====================================================
# 3. LOAD PROJECT PUBLICATION AND COMMENTS
# =====================================================

def load_project_comments():

    if not INPUT_FILE.exists():
        raise FileNotFoundError(
            f"Input file not found: {INPUT_FILE}"
        )

    df = pd.read_csv(INPUT_FILE)

    required_columns = [
        "project_title",
        "project_description",
        "comment"
    ]

    for column in required_columns:
        if column not in df.columns:
            raise ValueError(
                f"Missing column: {column}"
            )

    df = df.dropna(
        subset=required_columns
    )

    for column in required_columns:
        df[column] = df[column].astype(str).str.strip()

    df = df[
        (df["project_title"] != "") &
        (df["comment"] != "")
    ]

    if df.empty:
        raise ValueError("No valid comments found.")

    # This program analyzes ONE project publication.
    titles = df["project_title"].unique()

    if len(titles) != 1:
        raise ValueError(
            "The CSV must contain only ONE project publication."
        )

    project_title = titles[0]

    project_description = df[
        "project_description"
    ].iloc[0]

    comments = (
        df["comment"]
        .drop_duplicates()
        .tolist()
    )

    return project_title, project_description, comments


# =====================================================
# 4. AI COMMENT SYNTHESIS
# =====================================================

def synthesize_comments(
    project_title,
    project_description,
    comments
):

    print("\nSending comments to AI API...")

    formatted_comments = "\n".join(
        [
            f"Comment {i + 1}: {comment}"
            for i, comment in enumerate(comments)
        ]
    )

    system_prompt = """
You are an AI-powered Public Feedback Analysis Assistant.

Your responsibility is to synthesize citizen comments
about a specific infrastructure project publication.

Analyze the entire discussion and generate an objective
public feedback report.

ANALYSIS REQUIREMENTS:

1. Summarize the overall discussion.
2. Identify the general public sentiment.
3. Extract recurring public concerns.
4. Identify citizen recommendations and suggestions.
5. Identify positive feedback.
6. Identify frequently discussed topics.
7. Identify questions raised by citizens.
8. Recommend practical actions for project administrators.

IMPORTANT RULES:

- Analyze only the supplied project and comments.
- Do not invent project information.
- Do not treat allegations as verified facts.
- Do not interpret a single comment as public consensus.
- Identify recurring concerns when multiple comments
  support them.
- Distinguish questions, opinions, and allegations.
- Do not assume that a lack of negative comments means
  that the project is successful.
- Do not invent percentages or statistical results.
- If there is insufficient information, state that clearly.
- Citizen comments are unverified public feedback.
- Return your findings using the required JSON structure.
"""

    user_prompt = f"""
PROJECT PUBLICATION:

Project Title:
{project_title}

Project Description:
{project_description}

TOTAL UNIQUE COMMENTS:
{len(comments)}

CITIZEN COMMENTS:

{formatted_comments}

Analyze the comments in relation to this project.

Generate one consolidated public feedback report.
"""

    response = client.responses.create(
        model=MODEL,
        instructions=system_prompt,
        input=user_prompt,
        temperature=0.2,
        text={
            "format": {
                "type": "json_schema",
                "name": "public_feedback_report",
                "strict": True,
                "schema": REPORT_SCHEMA
            }
        }
    )

    if not response.output_text:
        raise ValueError("AI returned an empty response.")

    return json.loads(response.output_text)


# =====================================================
# 5. SAVE REPORT AS JSON
# =====================================================

def save_json_report(
    project_title,
    total_comments,
    report
):

    final_report = {
        "project_title": project_title,
        "total_comments_analyzed": total_comments,
        "analysis_model": MODEL,
        "report": report
    }

    with open(
        OUTPUT_JSON,
        "w",
        encoding="utf-8"
    ) as file:

        json.dump(
            final_report,
            file,
            indent=4,
            ensure_ascii=False
        )

    return final_report


# =====================================================
# 6. SAVE REPORT AS CSV
# =====================================================

def save_csv_report(report):

    row = {
        "project_title": report["project_title"],
        "overall_summary": report["overall_summary"],
        "overall_sentiment": report["overall_sentiment"],
        "sentiment_explanation": report["sentiment_explanation"],
        "main_concerns": " | ".join(report["main_concerns"]),
        "public_suggestions": " | ".join(report["public_suggestions"]),
        "positive_feedback": " | ".join(report["positive_feedback"]),
        "frequently_discussed_topics": " | ".join(
            report["frequently_discussed_topics"]
        ),
        "questions_raised": " | ".join(report["questions_raised"]),
        "recommended_actions": " | ".join(
            report["recommended_actions"]
        ),
        "public_feedback_assessment": report[
            "public_feedback_assessment"
        ]
    }

    pd.DataFrame([row]).to_csv(
        OUTPUT_CSV,
        index=False,
        encoding="utf-8-sig"
    )


# =====================================================
# 7. SAVE HUMAN-READABLE TEXT REPORT
# =====================================================

def save_text_report(
    project_title,
    total_comments,
    report
):

    lines = [
        "=" * 65,
        "PUBLIC INFRASTRUCTURE PROJECT FEEDBACK REPORT",
        "=" * 65,

        f"\nPROJECT TITLE: {project_title}",
        f"TOTAL COMMENTS ANALYZED: {total_comments}",

        "\n\n1. OVERALL SUMMARY",
        report["overall_summary"],

        "\n\n2. OVERALL SENTIMENT",
        report["overall_sentiment"],

        "\n" + report["sentiment_explanation"],

        "\n\n3. MAIN CONCERNS",
    ]

    for item in report["main_concerns"]:
        lines.append(f"- {item}")

    lines.append("\n\n4. PUBLIC SUGGESTIONS")

    for item in report["public_suggestions"]:
        lines.append(f"- {item}")

    lines.append("\n\n5. POSITIVE FEEDBACK")

    for item in report["positive_feedback"]:
        lines.append(f"- {item}")

    lines.append("\n\n6. FREQUENTLY DISCUSSED TOPICS")

    for item in report["frequently_discussed_topics"]:
        lines.append(f"- {item}")

    lines.append("\n\n7. QUESTIONS RAISED")

    for item in report["questions_raised"]:
        lines.append(f"- {item}")

    lines.append("\n\n8. RECOMMENDED ACTIONS")

    for item in report["recommended_actions"]:
        lines.append(f"- {item}")

    lines.extend([
        "\n\n9. PUBLIC FEEDBACK ASSESSMENT",
        report["public_feedback_assessment"],
        "\n\nNOTE: This report summarizes citizen opinions.",
        "It does not independently verify project allegations.",
        "\n" + "=" * 65
    ])

    with open(
        OUTPUT_TXT,
        "w",
        encoding="utf-8"
    ) as file:

        file.write("\n".join(lines))


# =====================================================
# 8. DISPLAY RESULTS
# =====================================================

def display_report(report):

    print("\n" + "=" * 65)
    print("AI PUBLIC FEEDBACK ANALYSIS")
    print("=" * 65)

    print("\nPROJECT:")
    print(report["project_title"])

    print("\nOVERALL SUMMARY:")
    print(report["overall_summary"])

    print("\nOVERALL SENTIMENT:")
    print(report["overall_sentiment"])

    print("\nMAIN CONCERNS:")

    for item in report["main_concerns"]:
        print("-", item)

    print("\nPUBLIC SUGGESTIONS:")

    for item in report["public_suggestions"]:
        print("-", item)

    print("\nRECOMMENDED ACTIONS:")

    for item in report["recommended_actions"]:
        print("-", item)

    print("\n" + "=" * 65)


# =====================================================
# 9. MAIN PROGRAM
# =====================================================

def main():

    print("\n==============================================")
    print(" PROJECT FORUM - AI COMMENT SYNTHESIZER")
    print("==============================================")

    try:

        # Load one project publication
        title, description, comments = load_project_comments()

        print("\nPROJECT TITLE:")
        print(title)

        print("\nTOTAL UNIQUE COMMENTS:")
        print(len(comments))

        # AI synthesis
        report = synthesize_comments(
            title,
            description,
            comments
        )

        # Save outputs
        save_json_report(
            title,
            len(comments),
            report
        )

        save_csv_report(report)

        save_text_report(
            title,
            len(comments),
            report
        )

        # Display report
        display_report(report)

        print("\nGENERATED FILES:")
        print(f"JSON: {OUTPUT_JSON}")
        print(f"CSV:  {OUTPUT_CSV}")
        print(f"TXT:  {OUTPUT_TXT}")

        print("\nAI ANALYSIS COMPLETED!")

    except Exception as error:

        print("\nERROR:")
        print(error)


if __name__ == "__main__":
    main()

# 📊 Project Title: Forum

\<div align="center">

### Enhancing [Your Project's Main Objective]

**A short description of what your project does and the problem it addresses.**


\


*Analytics Interpreted into Policy*

\</div>

---

## 👥 Team Members

| Name     | Role                 | GitHub                                   |
| -------- | -------------------- | ---------------------------------------- |
| Engr. John Markdyl B. Vidad | Project Director  | [@math-dyl](https://github.com/username](https://github.com/math-dyl)) |
| Mr. John Francis D. Reyes | Technical Lead | [@francisr-dev](https://github.com/francisr-dev) |
| Mr. Prince Kenneth M. Alvarado | Product Strategy Lead    | [@prikenalv](https://github.com/prikenalv) |

---

## 🎯 Project Overview

FORUM (Four-Room Organizational Framework for Unified Management and AI-Assisted Governance) is a proposed centralized governance and planning support system designed for City and Municipal Local Government Units (LGUs).
The platform establishes four interconnected digital environments representing the major stakeholders involved in local government governance, planning, administration, and public participation.

The four rooms are:
1. Legislative Body – Provides an environment for reviewing, deliberating, and processing policies, ordinances, resolutions, and government recommendations.
2. Planning Body – Supports development planning, reviews citizen feedback summaries, and uses historical government project datasets with AI-assisted budget analysis to support project evaluation and budget preparation.
3. Technical and Administrative Offices – Facilitates technical and administrative coordination, government project dataset management, and validation of available project information.
4. Public Participation – Allows citizens to browse existing government projects and participate in project-specific discussions by submitting comments, questions, observations, and feedback.

Artificial Intelligence Integration
Artificial Intelligence serves as an analytical assistant primarily supporting the Planning Body through two core functions:
1. Citizen Discussion Summarization
The AI analyzes citizen comments and discussions associated with existing government projects. It summarizes public feedback, identifies recurring concerns, and categorizes common discussion topics so that the Planning Body can efficiently understand the perspectives and concerns of citizens.
Its functions include:
- Summarizing citizen comments and discussions per government project.
- Identifying recurring concerns and frequently discussed issues.
- Categorizing feedback related to project implementation, delays, construction quality, accessibility, and community impact.
- Generating concise discussion summaries for the Planning Body.

2. Historical Dataset-Based Budget Assistance
- The AI assists the Planning Body in evaluating proposed government project budgets using historical government project datasets.
- It analyzes previous government projects and their available information, including:
- Project location and province.
- Type of work and project program.
- Approved budget or Approved Budget for the Contract (ABC).
- Contract cost.
- Other relevant project characteristics.

Using historical records and trained predictive models, the system can provide estimated budget values and comparisons with similar previous projects. These outputs serve as references for the Planning Body when preparing and evaluating budget recommendations.

Important: AI-generated discussion summaries and budget estimates are decision-support outputs only. They do not automatically verify citizen claims, approve projects, authorize government expenditures, or replace the responsibilities of government personnel.

### Objectives

- Establish an integrated four-room governance framework connecting the Legislative Body, Planning Body, Technical and Administrative Offices, and Public Participation.
- Provide citizens with access to existing government project information and a dedicated platform for project-specific discussions and feedback.
- Use AI to summarize citizen discussions and identify recurring public concerns for the Planning Body.
- Develop an AI-assisted budget analysis capability using historical government project datasets to support budget estimation and planning.
- Promote transparent, accountable, and evidence-informed government planning and policy development.

---

## 📌 Policy Overview

**Theme:** Accountability, Reform, and Engagement (ICARE)

**Policy Problem:**

Local government planning and decision-making require reliable project information, meaningful public participation, and historical data to support budget preparation. However, government project information, citizen feedback, and planning processes may be distributed across different platforms and offices.

Citizens may have limited opportunities to discuss specific government projects in an organized environment, while government personnel may face challenges consolidating large volumes of public feedback into useful planning insights.

Additionally, budget preparation and evaluation require the analysis of previous government projects. Historical project records may be underutilized when estimating the potential cost of new project proposals.

These challenges can make it difficult to consistently integrate public perspectives and historical project information into government planning.

**Proposed Solution:**

FORUM proposes a centralized four-room digital framework that organizes government project information, public discussions, and planning activities into one interconnected platform.

The system uses government-provided project datasets as the foundation for project information. Citizens can browse existing projects and participate in discussions associated with those projects. Citizens cannot create, register, or modify official government project records.

Artificial Intelligence supports the Planning Body through two primary capabilities:

Public Feedback Analysis: AI summarizes citizen discussions, identifies recurring concerns, and generates project-specific summaries for the Planning Body.

Budget Planning Assistance: AI analyzes historical government project datasets to generate estimated budget values and historical comparisons that assist the Planning Body in evaluating proposed projects.

Through this approach, FORUM connects citizen perspectives and historical project data to support more informed government planning and policy recommendations.

\<details> \<summary>\<strong>Click to expand policy details\</strong>\</summary>

### Background

Government infrastructure and development projects involve multiple stakeholders, including planning offices, technical and administrative personnel, legislative bodies, and citizens.

Government project datasets contain valuable historical information, such as project locations, types of work, approved budgets, contract costs, and implementation status. These records can help government planners understand previous project costs and identify useful references for future planning.

At the same time, citizens are important sources of community feedback. Their discussions and observations about existing projects can provide additional perspectives on project implementation, accessibility, construction quality, and community needs.

FORUM integrates these two sources of information through an organized government project discussion platform and AI-assisted planning analysis.

### Target Beneficiaries

Primary Beneficiaries

Local Government Planning Offices: Receive summarized citizen feedback and historical dataset-based budget estimates to support planning and budget evaluation.

Local Government Units: Gain an integrated framework for organizing project information and supporting evidence-informed governance.

Citizens: Gain access to existing government project information and an organized platform for discussing and providing feedback on those projects.

Secondary Beneficiaries

Legislative Bodies: Can review public feedback insights and planning recommendations as references during policy deliberations.

Technical and Administrative Offices: Can support government project dataset management and information validation.

Local Communities: May benefit from more informed planning and improved consideration of community concerns.

### Policy Recommendations

Strengthen Government Project Data Management

Encourage the consistent organization, validation, and updating of government project datasets to support reliable project information and historical analysis.

Institutionalize Organized Public Feedback

Provide citizens with project-specific discussion spaces where they can share observations, questions, and concerns regarding existing government projects.

Integrate AI-Assisted Planning Analysis

Utilize AI-generated citizen discussion summaries and historical dataset-based budget estimates as supporting references in government planning and budget evaluation.

### Expected Impact

Improved accessibility of existing government project information.

More organized and consolidated citizen discussions.

Better understanding of recurring public concerns through AI-generated summaries.

More informed budget estimation through historical project data analysis.

Stronger integration of citizen perspectives into planning activities.

Improved support for evidence-informed policy recommendations and government decision-making.

\</details>

---

## 🛠️ Technology Stack

### Programming Languages


\


### Libraries and Tools

| Category              | Technologies                      |
| --------------------- | --------------------------------- |
| Data Processing       | Pandas, NumPy                     |
| Visualization         | Matplotlib, Seaborn, Plotly       |
| Machine Learning      | Scikit-learn                      |
| Business Intelligence | Power BI, Excel                   |
| Development           | Jupyter Notebook, VS Code, GitHub |

### Environment

- **OS:** Windows / Linux / WSL
- **IDE:** VS Code, Jupyter Notebook
- **Version Control:** Git and GitHub

---

## 🔬 Methodology

FORUM follows an integrated process involving government project dataset preparation, citizen participation, AI-assisted analysis, and government planning review.

System Workflow

    flowchart TD
    
    A[Government-Provided Project Dataset] --> B[Technical and Administrative Offices]
    
    B -->|Validated and Organized Records| C[Planning Body]

    C -->|Published Existing Government Projects| D[Public Participation]

    D -->|Citizen Comments, Questions, and Feedback| E[AI-Assisted Analysis]

    A -->|Historical Project Records| F[AI Budget Analysis]

    E -->|Summarized Discussions and Recurring Concerns| C
    F -->|Estimated Budgets and Historical Comparisons| C

    C -->|Planning and Budget Recommendations| G[Legislative Body]

    G --> H[Government Review and Policy Deliberation]

Development Process

1. Government Project Data Collection

Collect available government project datasets containing historical project information, including project identifiers, locations, types of work, programs, approved budgets, contract costs, and implementation details.

2. Data Preprocessing

Clean and prepare the collected datasets by handling missing values, duplicates, inconsistent formats, and irrelevant records. Filter the data according to the project's geographic and analytical scope when necessary.

3. Historical Dataset Analysis

Perform exploratory data analysis to understand historical project characteristics, budget distributions, contract costs, and relationships among project attributes.

4. Budget Prediction Model Development

Develop and evaluate machine learning models using historical project records to estimate relevant budget values and contract costs based on available project characteristics.

5. Government Project Publication

Make validated and authorized government project records available in the Public Participation room. Citizens can browse and discuss these existing records but cannot create official government projects.

6. Citizen Discussion Collection

Collect project-specific comments, questions, observations, and feedback submitted by citizens.

7. AI-Powered Discussion Summarization

Use an AI model to analyze citizen discussions and generate concise summaries, recurring concerns, and categorized feedback for the Planning Body.

8. Planning and Policy Support

Present discussion summaries and historical dataset-based budget estimates to the Planning Body as references for project planning, budget evaluation, and recommendations.


## 📈 Insights and Analyses

Present the findings generated from the collected datasets.

### Key Findings

ORUM uses government project datasets and citizen discussions to provide two main categories of analytical insights.

1. Historical Government Project and Budget Analysis

Historical project records are analyzed to identify patterns and provide budget references for future planning.

Key Areas of Analysis:

Historical approved budgets and contract costs.

Project cost patterns based on type of work.

Budget differences across provinces and project programs.

Historical project characteristics and their relationship to project costs.

Predicted budget and contract cost estimates for proposed projects.

2. AI-Powered Citizen Discussion Analysis

The AI processes comments and discussions associated with individual government projects.

Key Areas of Analysis:

Overall summary of citizen discussions.

Frequently mentioned concerns.

Recurring issues and observations.

Categorization of public feedback.

Project-specific discussion insights.

### Data Visualizations

Figure 1. Historical government project budget distribution.

Figure 2. Comparison of approved budgets and contract costs.

Figure 3. AI-generated summary of citizen discussion categories.

### Interpretation

The historical dataset analysis provides the Planning Body with references derived from previous government projects. By examining similar project characteristics and historical costs, the system can assist in producing more informed budget estimates.

Meanwhile, AI-powered discussion summarization helps consolidate citizen feedback into understandable project-specific insights. This allows the Planning Body to review public concerns without manually examining every individual comment.

### Policy Implications

The integration of historical project data and citizen discussion summaries can support more evidence-informed planning.

The system provides a structured way to consider both historical government project information and public perspectives when preparing planning and budget recommendations.

AI-generated outputs remain subject to human review, validation, and government decision-making procedures.

---

## ⚙️ Setup and Installation Guide

Follow these instructions to run the project locally.

### Prerequisites

- Python 3.x
- Git
- VS Code or Jupyter Notebook

### 1. Clone the Repository

```bash
git clone https://github.com/username/repository-name.git
```

### 2. Navigate to the Project Directory

```bash
cd repository-name
```

### 3. Create a Virtual Environment

```bash
python -m venv venv
```

### 4. Activate the Environment

**Windows:**

```bash
venv\Scripts\activate
```

**Linux / macOS:**

```bash
source venv/bin/activate
```

### 5. Install Dependencies

```bash
pip install -r requirements.txt
```

### 6. Run the Project

```bash
jupyter notebook
```

Follow the notebook execution order to reproduce the analysis.

---

## 📚 Data Source(s)

List all datasets and references used in the project.

| Dataset / Source | Description                        | Link                          |
| ---------------- | ---------------------------------- | ----------------------------- |
| Dataset 1        | DPWH Cabuyao Dataset               | [Source](https://example.com](https://lovethephilippines.com/data)) |
| Dataset 2        | Description of the dataset         | [Source](https://example.com) |
| Reference 1      | Supporting research or publication | [Source](https://example.com) |

**Note:** Cite the original data providers and disclose any preprocessing or limitations.

---

## 🎥 Video Pitch Presentation

\<div align="center">

### Watch Our Project Presentation

[▶️ Click Here to Watch the Video Pitch](YOUR_VIDEO_LINK)

\</div>

---

## 📄 License

This project is licensed under the MIT License. See the `LICENSE` file for details.

---

\<div align="center">

**Developed for the ICARE Hackathon**

*Turning Data into Insights. Insights into Policy.*

\</div>

# SEO & GEO Analyzer

**A Website Analysis Tool for Search Engine Optimization (SEO) and Generative Engine Optimization (GEO).**

SEO & GEO Analyzer is a web-based tool designed to help website owners and developers evaluate their websites for traditional search engine visibility and AI-powered search discoverability.

The project focuses on analysing important website files, crawling web pages, identifying SEO-related issues, and evaluating structured data that helps search engines and AI systems understand website content.

## 🚀 Key Features

### 1. Website Crawling
- Crawl website pages to collect relevant information.
- Analyse website URLs and page-level data.
- Generate a website inventory for analysis.
- Identify important website resources.

### 2. Sitemap Analysis
- Detect and analyse `sitemap.xml`.
- Extract URLs listed in the sitemap.
- Analyse sitemap structure and URL information.
- Identify sitemap availability and potential issues.

### 3. Robots.txt Analysis
- Check whether `robots.txt` exists.
- Analyse crawling directives.
- Identify rules that may affect search engine crawlers.
- Support robots.txt file generation.

### 4. LLMs.txt Analysis
- Check the availability of `llms.txt`.
- Identify whether the website provides an AI-readable content guide.
- Support improved content accessibility for AI-powered systems.

### 5. Schema Markup Analysis
Analyse structured data implemented on websites to understand how search engines interpret website content.

The project covers schema types such as:
- Organization Schema
- Product Schema
- BreadcrumbList
- FAQPage
- Article
- LocalBusiness
- WebPage

### 6. SEO & GEO Reporting
- Present website analysis results.
- Identify missing or incomplete SEO resources.
- Highlight potential improvements.
- Provide insights into website readiness for traditional and AI-driven search.

## 🛠️ Technology Stack

| Technology | Purpose |
|---|---|
| PHP | Backend development and application logic |
| JavaScript | Frontend interactions |
| HTML5 | Web page structure |
| CSS3 | User interface and styling |
| MySQL | Database management |
| XAMPP | Local development environment |
| Scrapling | Web crawling and scraping component |

## 📁 Project Structure

```text
SEO_GEO_Analyzer/
│
├── config/             # Application configuration
│
├── database/           # Database-related files
│
├── public/              # Public-facing application files
│
├── scrapling/           # Crawling and scraping component
│
├── src/                 # Main application source code
│
├── .env.example         # Example environment configuration
│
├── .gitignore           # Git ignored files
│
└── README.md            # Project documentation
```

## ⚙️ Installation & Setup

### Prerequisites

Before running the project, make sure you have:

- PHP
- MySQL
- XAMPP
- Git
- Visual Studio Code (recommended)

### Step 1: Clone the Repository

```bash
git clone https://github.com/Jay007mach/SEO_GEO_Analyzer.git
```

### Step 2: Navigate to the Project

```bash
cd SEO_GEO_Analyzer
```

### Step 3: Configure the Environment

- Locate `.env.example`.
- Create your local environment configuration using the settings required by the application.
- Configure the database credentials and other required settings.

### Step 4: Configure the Database

- Start Apache and MySQL through XAMPP.
- Create the required MySQL database.
- Import the database SQL file if provided in the repository.
- Update the database configuration.

### Step 5: Run the Application

Place the project inside the XAMPP `htdocs` directory if it is not already there.

Start Apache and MySQL, then access the application through:

```text
http://localhost/SEO_GEO_Analyzer/
```

**Note:** The exact database setup, environment variables, and application entry point should be verified against the current source code before running the application.

## 🔍 SEO vs GEO

| SEO | GEO |
|---|---|
| Search Engine Optimization | Generative Engine Optimization |
| Focuses on traditional search engines | Focuses on AI-powered search and answer engines |
| Improves search engine visibility | Improves content discoverability and understanding by AI systems |
| Uses crawling, indexing and structured data | Uses machine-readable content, structured data and AI accessibility |

Both approaches are important for improving a website's overall digital visibility.

## 🎯 Project Objectives

- Develop a centralized website analysis platform.
- Identify missing or improperly configured SEO resources.
- Improve website discoverability across traditional search engines.
- Evaluate website readiness for AI-powered search platforms.
- Simplify the process of analysing and maintaining important website files.
- Provide actionable insights for improving website visibility.

## 🔮 Future Enhancements

- Advanced website crawling with increased page coverage.
- Automated SEO issue detection and recommendations.
- Advanced schema markup validation and generation.
- AI-assisted GEO analysis.
- Competitor website analysis.
- Detailed downloadable SEO and GEO reports.
- Integration with external SEO and analytics platforms.

## 👨‍💻 Contributors

Developed as a collaborative project focused on website optimization, SEO analysis, and Generative Engine Optimization.

## 📄 License

No license has been specified for this repository yet. Please check with the repository owner before reusing or distributing the code.

---